<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * অর্ডার স্ট্যাটাস বদলানোর একমাত্র জায়গা:
 * নিয়ম যাচাই, হিস্ট্রি, টাইমস্ট্যাম্প, স্টক ফেরত, কাস্টমারের কাউন্টার।
 */
class OrderStatusService
{
    public function change(Order $order, string $to, ?string $note = null, ?User $by = null, string $source = 'admin'): Order
    {
        if (! array_key_exists($to, Order::STATUSES)) {
            throw new InvalidArgumentException("Unknown status [$to]");
        }
        if (! $order->canTransitionTo($to)) {
            throw new InvalidArgumentException(sprintf('Cannot change order %s from %s to %s', $order->order_no, $order->status, $to));
        }

        $from = null;
        $updated = DB::transaction(function () use ($order, $to, $note, $by, $source, &$from) {
            /** @var Order $order */
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $order->canTransitionTo($to)) { // অন্য কেউ এর মধ্যে বদলে ফেললে
                throw new InvalidArgumentException('Order status changed by someone else, please reload.');
            }

            $from = $order->status;
            $order->status = $to;

            match ($to) {
                Order::CONFIRMED => $order->confirmed_at ??= now(),
                Order::SHIPPED => $order->shipped_at ??= now(),
                Order::DELIVERED, Order::PARTIAL_DELIVERED => $order->delivered_at = now(),
                Order::CANCELLED => $order->cancelled_at = now(),
                default => null,
            };

            if (in_array($to, Order::STOCK_RELEASING, true) && ! $order->stock_released) {
                // Returns মডিউল চালু থাকলে "Returned"-এ মাল গ্রহণ + QC-র পরে স্টকে ঢোকে (ফেজ ১২)
                if (! ($to === Order::RETURNED && \App\Support\Modules::enabled('returns'))) {
                    $this->releaseStock($order);
                }
                $order->stock_released = true;
            }

            $order->save();

            $customer = $order->customer;
            match ($to) {
                Order::DELIVERED => $customer->forceFill([
                    'delivered_orders' => $customer->delivered_orders + 1,
                    'total_spent' => (float) $customer->total_spent + (float) $order->total,
                ])->save(),
                Order::RETURNED => $customer->increment('returned_orders'),
                Order::CANCELLED => $customer->increment('cancelled_orders'),
                default => null,
            };
            // ডেলিভারির পর রিটার্ন হলে খরচের হিসাব থেকে বাদ
            if ($to === Order::RETURNED && in_array($from, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true)) {
                $customer->forceFill([
                    'delivered_orders' => max(0, $customer->delivered_orders - 1),
                    'total_spent' => max(0, (float) $customer->total_spent - (float) $order->total),
                ])->save();
            }

            $order->histories()->create([
                'from_status' => $from,
                'to_status' => $to,
                'note' => $note,
                'changed_by' => $by?->id,
                'source' => $source,
            ]);

            return $order;
        });

        // কাস্টমারকে মেসেজ (সেটিংসে চালু থাকলে)
        // ওয়ালেট (ফেজ ১৩): বাতিল/ডেলিভারির আগে ফেরত → খরচ করা টাকা ফেরত; ডেলিভারি → ক্যাশব্যাক; ডেলিভারির পর ফেরত → ক্যাশব্যাক ফেরত
        if (\App\Services\Wallet\WalletService::on()) {
            $wallet = app(\App\Services\Wallet\WalletService::class);
            $delivered = [Order::DELIVERED, Order::PARTIAL_DELIVERED];
            rescue(fn () => match (true) {
                $to === Order::CANCELLED, $to === Order::RETURNED && ! in_array($from, $delivered, true) => $wallet->refundOrderUse($updated),
                $to === Order::DELIVERED => $wallet->cashbackOnDelivered($updated),
                $to === Order::RETURNED => $wallet->reverseCashback($updated),
                default => null,
            }, report: true);
        }

        // মাল্টি-ভেন্ডর (ফেজ ১৫): ডেলিভারি → ভেন্ডরের আয়ের লাইন (কমিশন কেটে); ডেলিভারির পর ফেরত → উল্টো
        if (\App\Services\Marketplace\VendorService::on()) {
            $mv = app(\App\Services\Marketplace\VendorService::class);
            rescue(fn () => match (true) {
                $to === Order::DELIVERED => $mv->recordSale($updated),
                $to === Order::RETURNED && in_array($from, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true) => $mv->reverseOrder($updated),
                default => null,
            }, report: true);
        }

        // অর্ডার Returned → রিটার্ন তৈরি (মাল গ্রহণের অপেক্ষায়) — ফেজ ১২
        if ($to === Order::RETURNED && \App\Support\Modules::enabled('returns')) {
            rescue(fn () => app(\App\Services\Returns\ReturnService::class)->fromOrderReturned($updated->load('items'), $from), report: true);
        }

        $event = match ($to) {
            Order::CONFIRMED => 'order_confirmed',
            Order::SHIPPED => 'order_shipped',
            Order::DELIVERED => 'order_delivered',
            Order::CANCELLED => 'order_cancelled',
            default => null,
        };
        if ($event) {
            app(\App\Services\Notification\NotificationService::class)->notify($updated, $event);
        }
        // "কনফার্মের পরে Purchase" মোডে Facebook CAPI
        if ($to === Order::CONFIRMED
            && app(\App\Services\Marketing\ConversionsApi::class)->purchaseOn() === \App\Services\Marketing\ConversionsApi::ON_CONFIRMED) {
            \App\Jobs\SendPurchaseEvent::dispatch($updated->id);
        }

        return $updated;
    }

    private function releaseStock(Order $order): void
    {
        // যে গুদাম থেকে গিয়েছিল সেখানে ফেরত + লেজার (ফেজ ১১)
        app(\App\Services\Inventory\StockService::class)->unsellOrder($order->loadMissing('items'));
    }
}
