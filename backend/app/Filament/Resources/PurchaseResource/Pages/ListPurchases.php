<?php

namespace App\Filament\Resources\PurchaseResource\Pages;

use App\Filament\Resources\PurchaseResource;
use App\Filament\Resources\SupplierResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListPurchases extends ListRecords
{
    protected static string $resource = PurchaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('suppliers')->label('Suppliers')->icon('heroicon-o-building-office-2')->color('gray')
                ->url(SupplierResource::getUrl()),
            Actions\CreateAction::make()->label('New purchase'),
        ];
    }
}
