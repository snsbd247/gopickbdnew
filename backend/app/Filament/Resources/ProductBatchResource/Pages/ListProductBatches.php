<?php

namespace App\Filament\Resources\ProductBatchResource\Pages;

use App\Filament\Resources\ProductBatchResource;
use App\Filament\Support\NrListPage;
use App\Models\ProductBatch;
use App\Models\Warehouse;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListProductBatches extends ListRecords
{
    use NrListPage;

    protected static string $resource = ProductBatchResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Batches & expiry', 'subtitle' => 'Batches from purchases — oldest expiry is sold first. Sell or clear items before they expire.', 'icon' => 'heroicon-o-calendar-days', 'unit' => 'batches', 'search' => 'Search batch or product...'];
    }

    public function nrButtons(): array
    {
        return [];
    }

    private function live(): Builder
    {
        return ProductBatch::where('qty_left', '>', 0);
    }

    public function nrCards(): array
    {
        $today = now()->toDateString();
        $soon = now()->addDays(ProductBatchResource::SOON_DAYS)->toDateString();

        return [
            ['Batches in stock', $this->live()->count(), 'pink', 'heroicon-o-calendar-days', 'live'],
            ['Expired', $this->live()->whereNotNull('expiry_date')->where('expiry_date', '<', $today)->count(), 'red', 'heroicon-o-x-circle', 'expired'],
            ['Expire in 30 days', $this->live()->whereBetween('expiry_date', [$today, $soon])->count(), 'amber', 'heroicon-o-exclamation-triangle', 'soon'],
            ['Units expired', (int) $this->live()->whereNotNull('expiry_date')->where('expiry_date', '<', $today)->sum('qty_left'), 'purple', 'heroicon-o-cube', 'expired'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $q->where('qty_left', '>', 0);

        return match ($card) {
            'expired' => $q->whereNotNull('expiry_date')->where('expiry_date', '<', now()->toDateString()),
            'soon' => $q->whereBetween('expiry_date', [now()->toDateString(), now()->addDays(ProductBatchResource::SOON_DAYS)->toDateString()]),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'state' => ['In stock only', ['all' => 'Include finished batches']],
            'warehouse' => ['All warehouses', Warehouse::options()],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('state') !== 'all', fn ($q) => $q->where('qty_left', '>', 0));
        $q->when($this->fv('warehouse'), fn ($q, $v) => $q->where('warehouse_id', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['batch_no'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('batch_no', 'like', $like)->orWhereHas('product', fn ($p) => \App\Support\ProductSearch::apply($p, stripslashes(trim($like, '%')))));
    }
}
