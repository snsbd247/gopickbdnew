<?php

namespace App\Filament\Resources\WarehouseResource\Pages;

use App\Filament\Resources\WarehouseResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\DB;

class ManageWarehouses extends ManageRecords
{
    use NrListPage;

    protected static string $resource = WarehouseResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Warehouses', 'subtitle' => 'Godowns and shops that hold stock — online orders ship from the default first', 'icon' => 'heroicon-o-building-storefront', 'unit' => 'warehouses', 'search' => 'Search by name or code...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Transfers', 'icon' => 'heroicon-o-arrows-right-left', 'url' => \App\Filament\Resources\StockTransferResource::getUrl()],
            ['label' => 'Stock counts', 'icon' => 'heroicon-o-clipboard-document-check', 'url' => \App\Filament\Resources\StockCountResource::getUrl()],
            ['label' => 'Add Warehouse', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ];
    }

    public function createAction(): Actions\CreateAction
    {
        return Actions\CreateAction::make()->after(fn (Warehouse $record) => WarehouseResource::onlyOneDefault($record));
    }

    public function nrCards(): array
    {
        $t = DB::table('warehouse_stocks as s')->join('products as p', 'p.id', '=', 's.product_id')->whereNull('p.deleted_at')->where('s.qty', '>', 0)
            ->selectRaw('sum(s.qty) u, sum(s.qty * coalesce(p.cost_price,0)) v')->first();

        return [
            ['Warehouses', Warehouse::where('is_active', true)->count(), 'pink', 'heroicon-o-building-storefront', null],
            ['Units in stock', number_format((int) $t->u), 'blue', 'heroicon-o-cube', null],
            ['Stock value', Ui::money((float) $t->v), 'green', 'heroicon-o-banknotes', null],
            ['Negative lines', DB::table('warehouse_stocks')->where('qty', '<', 0)->count(), 'red', 'heroicon-o-exclamation-triangle', null],
            ['Open transfers', StockTransfer::where('status', 'draft')->count(), 'amber', 'heroicon-o-arrows-right-left', null],
            ['Default', Warehouse::where('is_default', true)->value('name') ?? '—', 'purple', 'heroicon-o-star', null],
        ];
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'code'];
    }
}
