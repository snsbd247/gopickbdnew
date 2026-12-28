<?php

namespace App\Filament\Resources\StockCountResource\Pages;

use App\Filament\Resources\StockCountResource;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Services\Inventory\Locations;
use App\Services\Inventory\StockService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Livewire\WithPagination;
use Throwable;

/**
 * গণনার শিট: প্রতিটা ঘরে গোনা সংখ্যা লিখলেই সেভ হয় (হাজারো পণ্য থাকলেও পেজে পেজে)।
 * খালি রাখা পণ্য বদলায় না।
 */
class CountSheet extends Page
{
    use InteractsWithRecord, WithPagination;

    protected static string $resource = StockCountResource::class;
    protected static string $view = 'filament.pages.count-sheet';

    public string $q = '';
    public string $show = 'all'; // all | pending | diff
    public string $rack = ''; // মডিউল locations: "room|rack" বা none

    /** @var array<int, ?string> item id => গোনা সংখ্যা */
    public array $counted = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Stock count '.$this->record->count_no.' — '.$this->record->warehouse?->name;
    }

    public function editable(): bool
    {
        return $this->record->status === 'draft' && \App\Support\Permissions::can('stock_counts', 'edit');
    }

    public function updatedCounted($value, $key): void
    {
        abort_unless($this->editable(), 403);
        $item = StockCountItem::where('stock_count_id', $this->record->id)->findOrFail((int) $key);
        $v = trim((string) $value);
        // গোনার মুহূর্তের সিস্টেম পরিমাণও লেখা হয়: Complete করার আগে বিক্রি হলে সেটা যেন মুছে না যায়
        $item->update(['counted_qty' => $v === '' ? null : max(0, \App\Support\Qty::forProduct($item->product, $v)),
            'system_qty' => app(\App\Services\Inventory\StockService::class)->qtyIn((int) $this->record->warehouse_id, (int) $item->product_id, $item->product_variant_id)]);
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function updatedRack(): void
    {
        $this->resetPage();
    }

    /** এই গুদামের র‍্যাকগুলো: "room|rack" => লেখা */
    public function racks(): array
    {
        return Locations::on() ? \App\Models\StockLocation::where('warehouse_id', $this->record->warehouse_id)->orderBy('sort')->get()
            ->mapWithKeys(fn ($l) => [$l->room.'|'.$l->rack => trim(($l->room ? 'Room '.$l->room.' · ' : '').'Rack '.$l->rack)])->all() : [];
    }

    /** একটা গণনার লাইনের মূল তাক (ভ্যারিয়েন্টের নিজেরটা আগে, নইলে পণ্যেরটা) — SQL-এ, যাতে তাকের ক্রমে সাজে */
    private function shelfSql(string $col): string
    {
        return "(select sl.{$col} from product_locations pl join stock_locations sl on sl.id = pl.stock_location_id
            where pl.product_id = stock_count_items.product_id and pl.vkey in (0, coalesce(stock_count_items.product_variant_id, 0)) and pl.is_main = 1 and sl.warehouse_id = ".(int) $this->record->warehouse_id.'
            order by pl.vkey desc limit 1)';
    }

    public function items()
    {
        $loc = Locations::on();
        $page = StockCountItem::where('stock_count_id', $this->record->id)->with(['product.mainImage', 'variant'])
            ->when(trim($this->q) !== '', fn ($q) => $q->whereHas('product', fn ($p) => \App\Support\ProductSearch::apply($p, $this->q)))
            ->when($this->show === 'pending', fn ($q) => $q->whereNull('counted_qty'))
            ->when($this->show === 'diff', fn ($q) => $q->whereNotNull('counted_qty')->whereColumn('counted_qty', '!=', 'system_qty'))
            ->when($loc && $this->rack === 'none', fn ($q) => $q->whereRaw($this->shelfSql('id').' is null'))
            ->when($loc && str_contains($this->rack, '|'), function ($q) {
                [$room, $rack] = explode('|', $this->rack, 2);
                $q->whereRaw("coalesce(".$this->shelfSql('room').", '') = ?", [$room])->whereRaw($this->shelfSql('rack').' = ?', [$rack]);
            })
            ->when($loc, fn ($q) => $q->orderByRaw($this->shelfSql('sort').' is null, '.$this->shelfSql('sort')))
            ->orderBy('id')->paginate(50);
        $places = app(Locations::class)->forProducts($page->pluck('product_id')->all(), $this->record->warehouse_id);
        foreach ($page as $i) {
            $i->place = Locations::text(Locations::pick($places, $i->product_id, $i->product_variant_id));
            $this->counted[$i->id] ??= $i->counted_qty === null ? null : (string) $i->counted_qty;
        }

        return $page;
    }

    public function summary(): array
    {
        $base = StockCountItem::where('stock_count_id', $this->record->id);

        return [
            'total' => (clone $base)->count(),
            'counted' => (clone $base)->whereNotNull('counted_qty')->count(),
            'diff' => (clone $base)->whereNotNull('counted_qty')->whereColumn('counted_qty', '!=', 'system_qty')->count(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label('All counts')->color('gray')->url(StockCountResource::getUrl()),
            Action::make('complete')->label('Complete count')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn () => $this->editable())->requiresConfirmation()
                ->modalDescription('Counted items are set to the counted number (differences are booked as inventory adjustment). Items left empty are not changed.')
                ->action(function () {
                    try {
                        $this->record = app(StockService::class)->completeCount($this->record);
                        Notification::make()->title('Count completed — stock updated')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
