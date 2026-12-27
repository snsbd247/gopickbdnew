<?php

namespace App\Filament\Pages\Pharmacy;

use App\Filament\Resources\CompanyReturnResource;
use App\Models\Medicine;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Pharmacy\CompanyReturns;
use App\Services\Pharmacy\Pharmacy;
use App\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use RuntimeException;

/** মেয়াদ শেষ হওয়ার কাছাকাছি ওষুধ কোম্পানি/সাপ্লায়ার ধরে; বেছে এক চাপে ফেরতের কাগজ */
class ExpiryReturn extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $title = 'Expiry & returns';
    protected static ?string $slug = 'pharmacy/expiry';
    protected static string $view = 'filament.pharmacy.expiry';
    protected static bool $shouldRegisterNavigation = false;

    public const MAX = 500;

    #[Url]
    public int $days = 0;

    #[Url]
    public string $company = '';

    #[Url]
    public string $supplier = '';

    #[Url]
    public string $wh = '';

    /** batch id => [on, qty] */
    public array $pick = [];

    public string $to = '';

    public string $note = '';

    public static function canAccess(): bool
    {
        return Pharmacy::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        $this->days = $this->days > 0 ? min(720, $this->days) : app(Pharmacy::class)->returnDays();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['days', 'company', 'supplier', 'wh'], true)) {
            $this->days = max(1, min(720, (int) $this->days));
            $this->pick = [];
            $this->to = ctype_digit($this->supplier) ? $this->supplier : '';
        }
    }

    public function canMake(): bool
    {
        return Permissions::can('pharmacy_returns', 'create');
    }

    /** ব্যাচগুলো, সাথে medicine আর সাপ্লায়ার (কেনা থেকে, না থাকলে ওষুধের সাধারণ সাপ্লায়ার) */
    private function batches(): Collection
    {
        $rows = app(CompanyReturns::class)->due($this->days)->with(['product', 'warehouse'])->when(ctype_digit($this->wh), fn ($q) => $q->where('warehouse_id', (int) $this->wh))
            ->orderBy('expiry_date')->orderBy('id')->limit(2000)->get();
        $med = Medicine::whereIn('product_id', $rows->pluck('product_id')->unique())->get()->keyBy('product_id');
        $bought = Purchase::withoutGlobalScope('branch')->whereIn('id', $rows->pluck('purchase_id')->filter()->unique())->pluck('supplier_id', 'id');

        return $rows->each(fn (ProductBatch $b) => $b->setRelation('medicine', $med->get($b->product_id))->setAttribute('sid', $bought[$b->purchase_id] ?? $med->get($b->product_id)?->supplier_id));
    }

    /** @return array{0: Collection, 1: array<string, string>, 2: array<int, string>} সারি, কোম্পানি, সাপ্লায়ার */
    public function data(): array
    {
        $all = $this->batches();
        $names = Supplier::orderBy('name')->pluck('name', 'id');
        $companies = $all->map(fn ($b) => $b->medicine?->company)->filter()->unique()->sort()->mapWithKeys(fn ($c) => [$c => $c])->all();
        $rows = $all->when($this->company !== '', fn ($c) => $c->filter(fn ($b) => $b->medicine?->company === $this->company))
            ->when($this->supplier !== '', fn ($c) => $c->filter(fn ($b) => $this->supplier === 'none' ? ! $b->sid : (string) $b->sid === $this->supplier))->take(self::MAX)->values();

        return [$rows, $companies, $names->all()];
    }

    public function warehouses(): array
    {
        return Warehouse::options();
    }

    public function pickAll(): void
    {
        [$rows] = $this->data();
        $on = $rows->contains(fn ($b) => empty($this->pick[$b->id]['on']));
        $this->pick = $on ? $rows->mapWithKeys(fn ($b) => [$b->id => ['on' => true, 'qty' => $this->pick[$b->id]['qty'] ?? $b->qty_left]])->all() : [];
    }

    public function make(): void
    {
        abort_unless($this->canMake(), 403);
        $qty = collect($this->pick)->filter(fn ($p) => ! empty($p['on']))->map(fn ($p, $id) => $p['qty'] ?? null)->all();
        $left = ProductBatch::whereIn('id', array_keys($qty))->pluck('qty_left', 'id');
        try {
            if (! ctype_digit($this->to) || ! Supplier::whereKey((int) $this->to)->exists()) {
                throw new RuntimeException('Choose who you are sending them to.');
            }
            // পরিমাণ না ছুঁলে পুরোটাই
            $r = app(CompanyReturns::class)->create((int) $this->to, collect($qty)->map(fn ($q, $id) => is_numeric($q) ? (float) $q : (float) ($left[$id] ?? 0))->all(), $this->note, auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        Notification::make()->title($r->return_no.' made')->body('The medicines are out of stock now. Print the paper and send it with them.')->success()->send();
        $this->redirect(CompanyReturnResource::getUrl('view', ['record' => $r]));
    }
}
