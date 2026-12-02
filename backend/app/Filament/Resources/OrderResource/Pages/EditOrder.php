<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    /** কুরিয়ারে যাওয়ার পর/বন্ধ অর্ডারে টাকার অংশ লক — নাম, ফোন, ঠিকানা, নোট সবসময় বদলানো যায় */
    public function chargesLocked(): bool
    {
        return ! in_array($this->getRecord()->status, OrderResource::EDITABLE_STATUSES, true);
    }

    /** মোট টাকা সবসময় সার্ভারে আবার হিসাব */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Order $order */
        $order = $this->getRecord();
        if ($this->chargesLocked()) {
            unset($data['discount'], $data['delivery_charge'], $data['delivery_zone_id']);

            return $data;
        }
        $discount = min((float) $data['discount'], (float) $order->subtotal);
        $total = round((float) $order->subtotal - $discount + (float) $data['delivery_charge'], 2);

        $data['discount'] = $discount;
        $data['total'] = $total;
        $data['cod_amount'] = max(0, $total - (float) $order->advance_paid);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->getRecord()->histories()->create([
            'from_status' => $this->getRecord()->status,
            'to_status' => $this->getRecord()->status,
            'note' => 'Order details edited',
            'changed_by' => auth()->id(),
            'source' => 'admin',
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
