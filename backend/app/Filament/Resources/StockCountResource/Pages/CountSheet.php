<?php

namespace App\Filament\Resources\StockCountResource\Pages;

use App\Filament\Resources\StockCountResource;
use App\Models\StockCount;
use App\Models\StockCountItem;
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
        return $this->record->status === 'draft';
    }

    public function updatedCounted($value, $key): void
    {
        abort_unless($this->editable(), 403);
        $item = StockCountItem::where('stock_count_id', $this->record->id)->findOrFail((int) $key);
        $v = trim((string) $value);
        $item->update(['counted_qty' => $v === '' ? null : max(0, \App\Support\Qty::forProduct($item->product, $v))]);
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function items()
    {
        $like = '%'.addcslashes($this->q, '%_\\').'%';
        $page = StockCountItem::where('stock_count_id', $this->record->id)->with(['product.mainImage', 'variant'])
            ->when($this->q !== '', fn ($q) => $q->whereHas('product', fn ($p) => $p->where('name->en', 'like', $like)->orWhere('name->bn', 'like', $like)->orWhere('sku', 'like', $like)))
            ->when($this->show === 'pending', fn ($q) => $q->whereNull('counted_qty'))
            ->when($this->show === 'diff', fn ($q) => $q->whereNotNull('counted_qty')->whereColumn('counted_qty', '!=', 'system_qty'))
            ->orderBy('id')->paginate(50);
        foreach ($page as $i) {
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
