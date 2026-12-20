<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\ProductPicker;
use App\Models\Order;
use App\Services\Order\OrderItemsEditor;
use App\Support\Qty;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * এক পাতায় সব (v1.30.2, মালিকের নির্দেশ): কাস্টমার/ঠিকানা/নোট সবসময়; পণ্য, পরিমাণ, দাম, ছাড়, ডেলিভারি চার্জ —
 * কুরিয়ারে যাওয়ার আগে পর্যন্ত। টাকা সবসময় সার্ভারে আবার হিসাব (OrderItemsEditor)।
 */
class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    /** কুরিয়ারে যাওয়ার পর/বন্ধ অর্ডারে টাকার অংশ লক — নাম, ফোন, ঠিকানা, নোট সবসময় বদলানো যায় */
    public function chargesLocked(): bool
    {
        return ! OrderItemsEditor::canEdit($this->getRecord());
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['lines'] = $this->getRecord()->items->map(fn ($i) => [
            'item' => $i->product_id.($i->product_variant_id ? '-'.$i->product_variant_id : ''),
            'qty' => Qty::of($i->qty),
            'unit_price' => (float) $i->unit_price,
        ])->values()->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Order $record */
        $lines = $data['lines'] ?? null;
        $charges = [$data['discount'] ?? null, $data['delivery_charge'] ?? null, $data['delivery_zone_id'] ?? null];
        unset($data['lines'], $data['discount'], $data['delivery_charge'], $data['delivery_zone_id'], $data['total'], $data['cod_amount']);

        try {
            return DB::transaction(function () use ($record, $data, $lines, $charges) {
                $record->update($data); // কাস্টমার, ঠিকানা, নোট
                [$disc, $del, $zone] = $charges;
                $disc = $disc !== null && $disc !== '' ? (float) $disc : null;
                $del = $del !== null && $del !== '' ? (float) $del : null;
                $zone = $zone ? (int) $zone : null;
                if (! $this->chargesLocked() && ! is_array($lines)) { // পণ্যের অংশ বন্ধ (পুরনো অর্ডার) — শুধু চার্জ
                    app(OrderItemsEditor::class)->updateCharges($record, auth()->user(), $disc, $del, $zone);
                } elseif (! $this->chargesLocked()) {
                    $parsed = array_map(function ($l) {
                        [$pid, $vid] = ProductPicker::parse($l['item'] ?? null);

                        return ['product_id' => $pid, 'variant_id' => $vid, 'qty' => $l['qty'] ?? 0, 'unit_price' => $l['unit_price'] ?? null];
                    }, array_values($lines));
                    app(OrderItemsEditor::class)->update($record, $parsed, auth()->user(), $disc, $del, $zone);
                }

                return $record->refresh();
            });
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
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
