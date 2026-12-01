<?php

namespace App\Filament\Resources\PurchaseResource\Pages;

use App\Filament\Resources\PurchaseResource;
use App\Services\Inventory\PurchaseService;
use Filament\Resources\Pages\EditRecord;

class EditPurchase extends EditRecord
{
    protected static string $resource = PurchaseResource::class;

    protected function afterSave(): void
    {
        app(PurchaseService::class)->recalc($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return PurchaseResource::getUrl();
    }
}
