<?php

namespace App\Services\Subscription;

use App\Models\Order;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Notification\NotificationService;
use App\Services\Order\OrderService;
use App\Services\Order\PreOrders;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Subscription (মডিউল `preorder` — "Pre-order & subscription", plan.md §১৪.জ-৩, v1.25.0)।
 *
 * একটা আগের অর্ডার থেকে তৈরি: একই পণ্য, পরিমাণ, ঠিকানা আর ডেলিভারি এলাকা; প্রতি সপ্তাহ / ২ সপ্তাহ / মাসে
 * `subscriptions:run` (দৈনিক সকাল ৭টা, শুধু মূল সাইট) নতুন অর্ডার তৈরি করে — দাম প্রতিবার এখনকার, ক্যাশ অন ডেলিভারি,
 * source `subscription`, স্ট্যাটাস Pending (আগের মতো কল/কনফার্ম করে পাঠাতে হয়)।
 * অর্ডার না হলে (স্টক নেই, পণ্য বন্ধ…) কারণ `last_error`-এ, আর পরের তারিখে আবার চেষ্টা।
 */
class Subscriptions
{
    /** কাস্টমার নিজে / স্টাফ যে অর্ডার থেকে বানাতে পারে না */
    private const NOT_FROM = [Order::CANCELLED, Order::RETURNED];

    public function __construct(private OrderService $orders, private NotificationService $notifications) {}

    public static function on(): bool
    {
        return PreOrders::on();
    }

    public static function nextAfter(CarbonInterface $d, string $every): CarbonInterface
    {
        return match ($every) {
            'week' => $d->copy()->addWeek(),
            '2weeks' => $d->copy()->addWeeks(2),
            default => $d->copy()->addMonthNoOverflow(),
        };
    }

    /** আগের অর্ডার থেকে সাবস্ক্রিপশন। প্রথম নতুন অর্ডার: অর্ডারের দিন + সময়কাল (অন্তত আগামীকাল) */
    public function fromOrder(Order $order, string $every, ?User $by = null, ?string $firstOn = null): Subscription
    {
        if (! static::on()) {
            throw new RuntimeException('Subscriptions are not available.');
        }
        if (! isset(Subscription::EVERY[$every])) {
            throw new RuntimeException('Choose how often.');
        }
        if (in_array($order->status, self::NOT_FROM, true) || $order->source === Order::SOURCE_POS || ! $order->delivery_zone_id) {
            throw new RuntimeException('This order cannot be repeated.');
        }
        $items = $order->items()->whereNotNull('product_id')->get()
            ->map(fn ($i) => ['product_id' => (int) $i->product_id, 'variant_id' => $i->product_variant_id ? (int) $i->product_variant_id : null, 'qty' => (float) $i->qty])
            ->values()->all();
        if (! $items) {
            throw new RuntimeException('This order cannot be repeated.');
        }
        $from = $order->subscription_id ? Subscription::find($order->subscription_id) : null; // সাবস্ক্রিপশনের অর্ডার থেকে আবার নয়
        $dup = Subscription::whereIn('status', [Subscription::ACTIVE, Subscription::PAUSED])
            ->where(fn ($q) => $q->where('from_order_id', $order->id)->when($from, fn ($q) => $q->orWhere('id', $from->id)))->exists();
        if ($dup) {
            throw new RuntimeException('This order already has a subscription.');
        }

        $next = $firstOn ? \Illuminate\Support\Carbon::parse($firstOn)->startOfDay() : static::nextAfter($order->created_at->copy()->startOfDay(), $every);
        if ($next->lte(today())) {
            $next = today()->addDay();
        }

        return Subscription::create([
            'customer_id' => $order->customer_id, 'user_id' => $order->user_id,
            'name' => $order->name, 'phone' => $order->phone, 'address' => $order->address, 'delivery_zone_id' => $order->delivery_zone_id,
            'items' => $items, 'every' => $every, 'next_on' => $next->toDateString(), 'status' => Subscription::ACTIVE,
            'from_order_id' => $order->id, 'locale' => $order->locale ?: 'en', 'created_by' => $by?->id,
        ]);
    }

    public function setEvery(Subscription $s, string $every): void
    {
        if (! isset(Subscription::EVERY[$every]) || $s->status === Subscription::CANCELLED) {
            throw new RuntimeException('Choose how often.');
        }
        $s->update(['every' => $every]);
    }

    public function pause(Subscription $s): void
    {
        if ($s->status !== Subscription::ACTIVE) {
            throw new RuntimeException('Only an active subscription can be paused.');
        }
        $s->update(['status' => Subscription::PAUSED]);
    }

    /** আবার চালু: পরের তারিখ পার হয়ে গেলে আগামীকাল থেকে */
    public function resume(Subscription $s): void
    {
        if ($s->status !== Subscription::PAUSED) {
            throw new RuntimeException('This subscription is not paused.');
        }
        $s->update(['status' => Subscription::ACTIVE, 'next_on' => $s->next_on->lte(today()) ? today()->addDay()->toDateString() : $s->next_on->toDateString()]);
    }

    /** পরের বারটা বাদ (তারিখ এক সময়কাল পিছিয়ে) */
    public function skip(Subscription $s): void
    {
        if ($s->status === Subscription::CANCELLED) {
            throw new RuntimeException('This subscription is cancelled.');
        }
        $s->update(['next_on' => static::nextAfter($s->next_on, $s->every)->toDateString()]);
    }

    public function cancel(Subscription $s): void
    {
        if ($s->status === Subscription::CANCELLED) {
            throw new RuntimeException('Already cancelled.');
        }
        $s->update(['status' => Subscription::CANCELLED]);
    }

    /** একটা সাবস্ক্রিপশনের অর্ডার এখনই (দৈনিক রান বা স্টাফের "Order now")। ফেরত: অর্ডার, না হলে null (কারণ last_error-এ) */
    public function placeNow(Subscription $s): ?Order
    {
        if ($s->status === Subscription::CANCELLED) {
            throw new RuntimeException('This subscription is cancelled.');
        }
        try {
            $order = $this->orders->place([
                'name' => $s->name, 'phone' => $s->phone, 'address' => $s->address, 'delivery_zone_id' => $s->delivery_zone_id,
                'items' => $s->items, 'payment_method' => 'cod', 'note' => $s->note,
            ], Order::SOURCE_SUBSCRIPTION, ['user_id' => $s->user_id, 'locale' => $s->locale, 'subscription_id' => $s->id]);
        } catch (\App\Services\Order\CheckoutException $e) {
            $s->update(['last_error' => mb_substr($e->getMessage(), 0, 255), 'last_run_at' => now()]);
            Log::info('Subscription order not placed', ['subscription' => $s->id, 'reason' => $e->getMessage()]);

            return null;
        }
        $s->update(['last_order_id' => $order->id, 'last_error' => null, 'last_run_at' => now(), 'orders_count' => $s->orders_count + 1]);
        $this->notifications->notify($order, 'order_placed');

        return $order;
    }

    /** দৈনিক: যাদের তারিখ এসেছে তাদের অর্ডার, তারপর পরের তারিখ। ফেরত: [placed, failed] */
    public function runDue(): array
    {
        if (! static::on()) {
            return [0, 0];
        }
        $placed = $failed = 0;
        Subscription::where('status', Subscription::ACTIVE)->whereDate('next_on', '<=', today())->orderBy('id')
            ->each(function (Subscription $s) use (&$placed, &$failed) {
                // একই দিনে দুবার নয় (রান মাঝপথে থেমে আবার চললে)
                if ($s->last_run_at?->isToday()) {
                    return;
                }
                try {
                    $this->placeNow($s) ? $placed++ : $failed++;
                } catch (\Throwable $e) {
                    report($e);
                    $s->update(['last_error' => 'Could not place the order.', 'last_run_at' => now()]);
                    $failed++;
                }
                $next = $s->next_on;
                do {
                    $next = static::nextAfter($next, $s->every);
                } while ($next->lte(today()));
                $s->update(['next_on' => $next->toDateString()]);
            });

        return [$placed, $failed];
    }

    /** কাস্টমার/অ্যাডমিনকে দেখানোর জন্য পণ্যের নাম আর পরিমাণ */
    public static function itemsLabel(Subscription $s): string
    {
        $names = \App\Models\Product::withTrashed()->whereIn('id', collect($s->items)->pluck('product_id'))->get()->keyBy('id');

        return collect($s->items)->map(fn ($i) => ($names[$i['product_id']]?->name ?? 'Product #'.$i['product_id']).' × '.\App\Support\Qty::label((float) $i['qty'], null))->implode(', ');
    }
}
