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
            $order = Order::withoutGlobalScope('branch')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $order->canTransitionTo($to)) { // অন্য কেউ এর মধ্যে বদলে ফেললে
                throw new InvalidArgumentException('Order status changed by someone else, please reload.');
            }

            $from = $order->status;
            // ডেলিভারির পর আংশিক রিটার্ন গ্রহণ হয়েছে কিন্তু টাকা ফেরতের ধাপ বাকি: আগে সেটা শেষ (নইলে পরে রিফান্ড ভুল হিসাবে যায়)
            if ($to === Order::RETURNED && in_array($from, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true)
                && ($open = \App\Models\ReturnRequest::where('order_id', $order->id)->where('status', 'received')->where('revenue_recognized', true)->value('return_no'))) {
                throw new InvalidArgumentException('Finish return '.$open.' first (refund step), then mark the whole order Returned.');
            }
            // সিরিয়ালের পণ্য (মডিউল serials): পাঠানোর/হাতে দেয়ার আগে প্রতিটা পিসের সিরিয়াল বসাতে হবে
            if ($source === 'admin' && in_array($to, [Order::SHIPPED, Order::DELIVERED, Order::PARTIAL_DELIVERED], true)
                && ! $order->isCounterSale() && ($miss = \App\Services\Serial\Serials::missing($order))) {
                throw new InvalidArgumentException('Assign serial numbers first: '.$miss.' (Order page → Serial numbers).');
            }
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
            // নিজের রাইডারের কাছে থাকা পার্সেল: স্টাফ এখান থেকে স্ট্যাটাস বদলালে শিপমেন্টও শেষ হয় (নইলে রাইডারের তালিকায় আটকে থাকে, COD-ও জমা নেয়া যায় না)
            if (in_array($to, [Order::DELIVERED, Order::RETURNED, Order::CANCELLED], true)) {
                $order->shipments()->where('courier', \App\Models\Shipment::RIDER)->where('is_final', false)->get()
                    ->each(fn ($s) => $s->update(['courier_status' => $to === Order::DELIVERED ? 'delivered' : 'returned', 'is_final' => true, 'last_synced_at' => now()]));
            }
            if ($to === Order::CANCELLED) {
                $this->releaseOffers($order);
            }
            if (in_array($to, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true)) {
                app(\App\Services\Serial\Serials::class)->startWarranty($order); // ওয়ারেন্টি = ডেলিভারির দিন থেকে
            }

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
        // ফেরত/উল্টানো মডিউল বন্ধ থাকলেও হয় (আগে খরচ করা টাকা যেন আটকে না যায়); নতুন ক্যাশব্যাক শুধু চালু থাকলে
        if (\App\Services\Wallet\WalletService::on() || (float) $updated->wallet_used > 0 || $to === Order::RETURNED) {
            $wallet = app(\App\Services\Wallet\WalletService::class);
            $delivered = [Order::DELIVERED, Order::PARTIAL_DELIVERED];
            rescue(fn () => match (true) {
                $to === Order::CANCELLED, $to === Order::RETURNED && ! in_array($from, $delivered, true) => $wallet->refundOrderUse($updated),
                $to === Order::DELIVERED && \App\Services\Wallet\WalletService::on() => $wallet->cashbackOnDelivered($updated),
                $to === Order::RETURNED => $wallet->reverseCashback($updated),
                default => null,
            }, report: true);
        }

        // মাল্টি-ভেন্ডর (ফেজ ১৫): ডেলিভারি → ভেন্ডরের আয়ের লাইন (কমিশন কেটে); ডেলিভারির পর ফেরত → উল্টো
        // (উল্টানো মডিউল বন্ধ থাকলেও হয়; আয় না থাকলে কিছু করে না)
        if (\App\Services\Marketplace\VendorService::on() || $to === Order::RETURNED) {
            $mv = app(\App\Services\Marketplace\VendorService::class);
            rescue(fn () => match (true) {
                $to === Order::DELIVERED && \App\Services\Marketplace\VendorService::on() => $mv->recordSale($updated),
                $to === Order::RETURNED && in_array($from, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true) => $mv->reverseOrder($updated),
                default => null,
            }, report: true);
        }

        // Affiliate কমিশন: Delivered → earned; বাতিল/ফেরত → cancelled (মডিউল affiliate)
        if ($updated->affiliate_id && ! \App\Sync\Node::isLocal()) { // মডিউল বন্ধ থাকলেও আগের অর্ডারের কমিশন ঠিক থাকে
            rescue(fn () => app(\App\Services\Affiliate\Affiliates::class)->onStatus($updated, $to), report: true);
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
            // Customer app (PWA) — ফোনে push (v1.31.0)
            if (\App\Services\Push\Push::on()) {
                rescue(fn () => app(\App\Services\Push\Push::class)->orderStatus($updated, $to), report: true);
            }
        }
        // "কনফার্মের পরে Purchase" মোডে Facebook CAPI
        if ($to === Order::CONFIRMED
            && app(\App\Services\Marketing\ConversionsApi::class)->purchaseOn() === \App\Services\Marketing\ConversionsApi::ON_CONFIRMED) {
            \App\Jobs\SendPurchaseEvent::dispatch($updated->id);
        }

        return $updated;
    }

    /**
     * ভুল করে Delivered হলে উল্টানো (v1.18.0, মালিকের অনুরোধ) — সাধারণ স্ট্যাটাস-নিয়মের বাইরে, শুধু Super Admin/Manager।
     * Delivered/Partial → Shipped (কুরিয়ার ট্র্যাকিং আবার চালু) বা Confirmed (নতুন করে পাঠানো যাবে)।
     * উল্টায়: delivered_at, কাস্টমারের delivered/total_spent, হিসাবের "order.delivered" এন্ট্রি (AccountingObserver),
     * ওয়ালেট ক্যাশব্যাক, ভেন্ডরের আয়। কাস্টমারকে কোনো মেসেজ যায় না। কুরিয়ারের COD সেটেল হয়ে গেলে আটকায়।
     */
    public function undoDelivery(Order $order, string $to, string $reason, ?User $by = null): Order
    {
        $delivered = [Order::DELIVERED, Order::PARTIAL_DELIVERED];
        if (! in_array($to, [Order::SHIPPED, Order::CONFIRMED], true)) {
            throw new InvalidArgumentException('Delivery can only be undone to Shipped or Confirmed.');
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Please write why the delivery is being undone.');
        }

        $from = null;
        $updated = DB::transaction(function () use ($order, $to, $reason, $by, $delivered, &$from) {
            /** @var Order $order */
            $order = Order::withoutGlobalScope('branch')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, $delivered, true)) {
                throw new InvalidArgumentException('Only a delivered order can be undone (it is '.(Order::STATUSES[$order->status] ?? $order->status).' now).');
            }
            if ($order->shipments()->where('cod_settled', true)->exists()) {
                throw new InvalidArgumentException('The courier has already settled the COD for this order — undo the settlement first.');
            }

            // মাল ফেরত গ্রহণ হয়ে গেলে উল্টানো যায় না: স্টক দুবার ফিরত
            if ($ret = \App\Models\ReturnRequest::where('order_id', $order->id)->whereIn('status', ['received', 'completed'])->value('return_no')) {
                throw new InvalidArgumentException('Goods of this order already came back ('.$ret.'), so the delivery cannot be undone. Mark the order Returned instead.');
            }

            $from = $order->status;
            $order->status = $to;
            $order->delivered_at = null;
            if ($to === Order::CONFIRMED) {
                $order->shipped_at = null;
            }
            $order->save();
            app(\App\Services\Serial\Serials::class)->clearWarranty($order);

            $latest = $order->shipments()->latest('id')->first();
            if ($latest) {
                // Shipped → কুরিয়ারের সিঙ্ক/webhook আবার চলবে; Confirmed → শিপমেন্ট বন্ধ, নতুন করে পাঠানো যাবে
                // নিজের রাইডার: "delivered" মুছে যায়, নইলে একই COD দুবার জমা চাইত
                $latest->update(['is_final' => $to === Order::CONFIRMED]
                    + ($latest->courier === \App\Models\Shipment::RIDER ? ['courier_status' => $to === Order::CONFIRMED ? 'returned' : 'assigned'] : []));
            }

            $customer = $order->customer;
            $customer?->forceFill([
                'delivered_orders' => max(0, $customer->delivered_orders - 1),
                'total_spent' => max(0, (float) $customer->total_spent - (float) $order->total),
            ])->save();

            $order->histories()->create([
                'from_status' => $from,
                'to_status' => $to,
                'note' => 'Delivery undone: '.trim($reason),
                'changed_by' => $by?->id,
                'source' => 'admin',
            ]);

            return $order;
        });

        if ($updated->affiliate_id && ! \App\Sync\Node::isLocal()) {
            rescue(fn () => app(\App\Services\Affiliate\Affiliates::class)->onUndoDelivery($updated), report: true);
        }
        rescue(fn () => app(\App\Services\Wallet\WalletService::class)->reverseCashback($updated), report: true);
        rescue(fn () => app(\App\Services\Marketplace\VendorService::class)->undoOrder($updated), report: true);

        return $updated;
    }

    /** বাতিল অর্ডার: কুপনের সীমা আর flash অফারের পরিমাণ ফেরত (নইলে বাতিল অর্ডারেই সীমা শেষ হয়ে যায়) */
    private function releaseOffers(Order $order): void
    {
        if ($order->coupon_id) {
            \App\Models\Coupon::whereKey($order->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
        }
        app(\App\Services\Marketing\Offers::class)->release($order);
    }

    private function releaseStock(Order $order): void
    {
        // যে গুদাম থেকে গিয়েছিল সেখানে ফেরত + লেজার (ফেজ ১১)
        app(\App\Services\Inventory\StockService::class)->unsellOrder($order->loadMissing('items'));
    }
}
