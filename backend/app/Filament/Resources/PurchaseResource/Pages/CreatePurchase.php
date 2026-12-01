<?php

namespace App\Filament\Resources\PurchaseResource\Pages;

use App\Filament\Resources\PurchaseResource;
use App\Models\Purchase;
use App\Services\Inventory\PurchaseService;
use Filament\Resources\Pages\CreateRecord;

class CreatePurchase extends CreateRecord
{
    protected static string $resource = PurchaseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['purchase_no' => Purchase::nextNumber(), 'created_by' => auth()->id()];
    }

    protected function afterCreate(): void
    {
        app(PurchaseService::class)->recalc($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return PurchaseResource::getUrl();
    }
}
