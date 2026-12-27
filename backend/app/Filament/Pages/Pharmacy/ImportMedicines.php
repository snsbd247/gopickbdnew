<?php

namespace App\Filament\Pages\Pharmacy;

use App\Models\Category;
use App\Models\Warehouse;
use App\Services\Pharmacy\MedicineImport;
use App\Services\Pharmacy\Pharmacy;
use App\Support\Permissions;
use App\Support\SheetReader;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\WithFileUploads;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** ওষুধের তালিকা ফাইল থেকে: আগে যাচাই, ঠিক থাকলে সেভ */
class ImportMedicines extends Page
{
    use WithFileUploads;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';
    protected static ?string $title = 'Import medicines';
    protected static ?string $slug = 'pharmacy/import';
    protected static string $view = 'filament.pharmacy.import';
    protected static bool $shouldRegisterNavigation = false;

    public $file = null;

    public string $priceUnit = 'strip';

    public string $stockUnit = 'piece';

    public ?int $warehouseId = null;

    public ?int $categoryId = null;

    /** যাচাইয়ের ফল: [ok, stock, errors, sample] */
    public ?array $report = null;

    public const UNITS = ['piece' => 'One piece', 'strip' => 'One strip', 'box' => 'One box'];

    public static function canAccess(): bool
    {
        return Pharmacy::on() && Permissions::canOpen(static::class) && Permissions::can('products', 'create');
    }

    public function mount(): void
    {
        $this->warehouseId = (int) array_key_first(Warehouse::options()) ?: null;
        $this->categoryId = Category::where('slug', 'medicine')->value('id');
    }

    public function categories(): array
    {
        return Category::where('is_active', true)->orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name])->all();
    }

    public function updated(): void
    {
        $this->report = null; // কিছু বদলালে আবার যাচাই
    }

    private function read(): array
    {
        $this->validate(['file' => 'required|file|max:5120', 'warehouseId' => 'required', 'priceUnit' => 'in:piece,strip,box', 'stockUnit' => 'in:piece,strip,box'], [], ['file' => 'file', 'warehouseId' => 'warehouse']);
        if (! array_key_exists((int) $this->warehouseId, Warehouse::options())) {
            throw new RuntimeException('Choose the shop / warehouse.');
        }

        return app(MedicineImport::class)->read(SheetReader::rows($this->file->getRealPath(), $this->file->getClientOriginalExtension()), ['price_unit' => $this->priceUnit, 'stock_unit' => $this->stockUnit]);
    }

    public function check(): void
    {
        abort_unless(static::canAccess(), 403);
        try {
            $r = $this->read();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        $this->report = ['ok' => count($r['rows']), 'stock' => count(array_filter($r['rows'], fn ($x) => $x['stock'] > 0)), 'bad' => count($r['errors']),
            'errors' => collect($r['errors'])->take(50)->map(fn ($e, $l) => ['line' => $l, 'text' => $e])->values()->all(), 'sample' => array_slice(array_values($r['rows']), 0, 8)];
    }

    public function import(): void
    {
        abort_unless(static::canAccess(), 403);
        set_time_limit(300);
        try {
            $r = $this->read();
            if (! $r['rows']) {
                throw new RuntimeException('There is no row to import.');
            }
            $n = app(MedicineImport::class)->save($r['rows'], (int) $this->warehouseId, $this->categoryId && isset($this->categories()[$this->categoryId]) ? (int) $this->categoryId : MedicineImport::category());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        Notification::make()->title($n['created'].' new medicines, '.$n['updated'].' updated')->body($n['batches'].' batches added to stock'.($n['skipped'] ? '. '.$n['skipped'].' batches were already there and were not added again.' : '.')
            .($r['errors'] ? ' '.count($r['errors']).' rows were left out.' : ''))->success()->persistent()->send();
        $this->reset('file', 'report');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $h = fopen('php://output', 'w');
            fputcsv($h, MedicineImport::TEMPLATE);
            fputcsv($h, ['Example 500', 'Paracetamol', '500 mg', 'Tablet', 'Company name', 'Supplier name', '', 10, 10, 12, 10.5, 'No', 'B001', now()->addYears(2)->format('Y-m-d'), 200, 50]);
            fclose($h);
        }, 'medicines.csv', ['Content-Type' => 'text/csv']);
    }
}
