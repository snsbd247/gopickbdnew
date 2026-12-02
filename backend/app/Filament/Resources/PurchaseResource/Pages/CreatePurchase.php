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
        $this->paidNow = (float) ($data['paid'] ?? 0);
        $data['paid'] = 0; // পেমেন্ট আলাদা লাইনে (হিসাবে এন্ট্রিসহ) — নিচে

        return $data + ['purchase_no' => Purchase::nextNumber(), 'created_by' => auth()->id()];
    }

    private float $paidNow = 0;

    protected function afterCreate(): void
    {
        $p = app(PurchaseService::class)->recalc($this->record);
        if ($this->paidNow > 0) {
            $amount = min($this->paidNow, (float) $p->total);
            if ($amount > 0) {
                app(PurchaseService::class)->pay($p, $amount, ($this->data['paid_from'] ?? null) ? (int) $this->data['paid_from'] : null, null, auth()->user(), $p->purchase_date?->toDateString());
            }
        }
    }

    protected function getRedirectUrl(): string
    {
        return PurchaseResource::getUrl();
    }
}
