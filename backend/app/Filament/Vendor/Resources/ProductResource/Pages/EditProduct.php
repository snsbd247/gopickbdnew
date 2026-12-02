<?php

namespace App\Filament\Vendor\Resources\ProductResource\Pages;

use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\ProductResource;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    /** ভেন্ডর শুধু নিজের লেখা অংশ বদলায়; বদলালেই আবার অনুমোদনের অপেক্ষায় */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless((int) $this->record->vendor_id === CurrentVendor::id(), 403);
        unset($data['vendor_id'], $data['slug'], $data['cost_price'], $data['is_featured'], $data['commission_type'], $data['commission_value'], $data['approval_status']);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->record->forceFill(['approval_status' => 'pending', 'approval_note' => null])->save();
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Saved — sent to the shop for approval again';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
