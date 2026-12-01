<?php

namespace App\Filament\Resources\SupplierResource\Pages;

use App\Filament\Resources\SupplierResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageSuppliers extends ManageRecords
{
    protected static string $resource = SupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('purchases')->label('Purchases')->icon('heroicon-o-arrow-left')->color('gray')
                ->url(\App\Filament\Resources\PurchaseResource::getUrl()),
            Actions\CreateAction::make(),
        ];
    }
}
