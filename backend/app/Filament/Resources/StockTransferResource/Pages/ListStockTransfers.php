<?php

namespace App\Filament\Resources\StockTransferResource\Pages;

use App\Filament\Resources\StockTransferResource;
use App\Filament\Support\NrListPage;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListStockTransfers extends ListRecords
{
    use NrListPage;

    protected static string $resource = StockTransferResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Stock transfers', 'subtitle' => 'Move stock between warehouses — stock changes only when you press Complete', 'icon' => 'heroicon-o-arrows-right-left', 'unit' => 'transfers', 'search' => 'Search transfer no...'];
    }

    public function nrCards(): array
    {
        $c = fn (?string $s = null) => StockTransfer::when($s, fn ($q) => $q->where('status', $s))->count();

        return [
            ['All', $c(), 'pink', 'heroicon-o-arrows-right-left', null],
            ['Draft', $c('draft'), 'amber', 'heroicon-o-pencil-square', 'draft'],
            ['Completed', $c('completed'), 'green', 'heroicon-o-check-circle', 'completed'],
            ['Cancelled', $c('cancelled'), 'red', 'heroicon-o-x-circle', 'cancelled'],
            ['This month', StockTransfer::where('transfer_date', '>=', now()->startOfMonth()->toDateString())->count(), 'blue', 'heroicon-o-calendar', null],
            ['Warehouses', Warehouse::where('is_active', true)->count(), 'purple', 'heroicon-o-building-storefront', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('status', $card);
    }

    public function nrFilters(): array
    {
        return ['status' => ['All statuses', StockTransfer::STATUSES], 'warehouse' => ['Any warehouse', Warehouse::options()]];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));
        $q->when($this->fv('warehouse'), fn ($q, $v) => $q->where(fn ($w) => $w->where('from_warehouse_id', $v)->orWhere('to_warehouse_id', $v)));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['transfer_no'];
    }
}
