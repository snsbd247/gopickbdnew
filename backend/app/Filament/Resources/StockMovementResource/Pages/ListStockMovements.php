<?php

namespace App\Filament\Resources\StockMovementResource\Pages;

use App\Filament\Resources\StockMovementResource;
use App\Filament\Support\NrListPage;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class ListStockMovements extends ListRecords
{
    use NrListPage;

    protected static string $resource = StockMovementResource::class;

    /** একটা প্রোডাক্টের ইতিহাস: ?product=12 */
    #[Url]
    public ?string $product = null;

    public function nrMeta(): array
    {
        return ['title' => 'Stock movements', 'subtitle' => 'Every unit in and out — orders, purchases, transfers, counts and edits', 'icon' => 'heroicon-o-queue-list', 'unit' => 'movements', 'search' => 'Search product name or note...'];
    }

    public function nrButtons(): array
    {
        return [];
    }

    public function nrCards(): array
    {
        $today = now()->startOfDay();
        $sum = fn (array $types) => \App\Support\Qty::of(StockMovement::where('created_at', '>=', $today)->whereIn('type', $types)->sum('qty'));

        return [
            ['Moves today', StockMovement::where('created_at', '>=', $today)->count(), 'pink', 'heroicon-o-queue-list', 'today'],
            ['Sold today', abs($sum(['sale'])), 'blue', 'heroicon-o-shopping-cart', 'sale'],
            ['Received today', $sum(['purchase']), 'green', 'heroicon-o-truck', 'purchase'],
            ['Returned today', $sum(['sale_cancel', 'return']), 'purple', 'heroicon-o-arrow-uturn-left', 'sale_cancel'],
            ['Adjusted today', StockMovement::where('created_at', '>=', $today)->whereIn('type', ['adjustment', 'count', 'manual'])->count(), 'amber', 'heroicon-o-adjustments-horizontal', 'adjustment'],
            ['Damaged today', abs($sum(['damage'])), 'red', 'heroicon-o-exclamation-triangle', 'damage'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $q->where('created_at', '>=', now()->startOfDay());

        return match ($card) {
            'sale_cancel' => $q->whereIn('type', ['sale_cancel', 'return']),
            'adjustment' => $q->whereIn('type', ['adjustment', 'count', 'manual']),
            'today' => $q,
            default => $q->where('type', $card),
        };
    }

    public function nrFilters(): array
    {
        return [
            'type' => ['All types', StockMovement::TYPES],
            'warehouse' => ['All warehouses', Warehouse::options()],
            'date' => ['Any time', ['today' => 'Today', '7d' => 'Last 7 days', 'month' => 'This month']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->product, fn ($q, $v) => $q->where('product_id', (int) $v));
        $q->when($this->fv('type'), fn ($q, $v) => $q->where('type', $v));
        $q->when($this->fv('warehouse'), fn ($q, $v) => $q->where('warehouse_id', $v));
        $from = match ($this->fv('date')) {
            'today' => now()->startOfDay(), '7d' => now()->subDays(6)->startOfDay(), 'month' => now()->startOfMonth(), default => null,
        };
        $q->when($from, fn ($q) => $q->where('created_at', '>=', $from));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['note'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('note', 'like', $like)
            ->orWhereHas('product', fn ($p) => $p->where('name->en', 'like', $like)->orWhere('name->bn', 'like', $like)->orWhere('sku', 'like', $like)));
    }
}
