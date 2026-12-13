<?php

namespace App\Filament\Resources\BranchResource\Pages;

use App\Filament\Resources\BranchResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Branch;
use App\Models\Order;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageBranches extends ManageRecords
{
    use NrListPage;

    protected static string $resource = BranchResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Branches', 'subtitle' => 'Shops and branches — each has its own stock, staff, cash and reports; online orders ship from the head office', 'icon' => 'heroicon-o-building-office-2', 'unit' => 'branches', 'search' => 'Search by name or code...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Warehouses', 'icon' => 'heroicon-o-building-storefront', 'url' => \App\Filament\Resources\WarehouseResource::getUrl()],
            ['label' => 'Transfers', 'icon' => 'heroicon-o-arrows-right-left', 'url' => \App\Filament\Resources\StockTransferResource::getUrl()],
            ['label' => 'Add Branch', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ];
    }

    public function createAction(): Actions\CreateAction
    {
        return Actions\CreateAction::make()->using(fn (array $data) => BranchResource::saveWith(null, $data));
    }

    public function nrCards(): array
    {
        $today = Order::withoutGlobalScope('branch')->whereDate('created_at', today())->whereNotIn('status', [Order::CANCELLED]);

        return [
            ['Branches', Branch::where('is_active', true)->count(), 'pink', 'heroicon-o-building-office-2', null],
            ['Orders today', (clone $today)->count(), 'blue', 'heroicon-o-shopping-bag', null],
            ['Sales today', Ui::money((float) (clone $today)->sum('total')), 'green', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'code'];
    }
}
