<?php

namespace App\Services\Push;

use App\Jobs\SendPush;
use App\Models\Order;
use App\Models\PushCampaign;
use App\Models\PushMessage;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Modules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Customer app (PWA) — push নোটিফিকেশন (মডিউল customer_app, plan.md §১৪.জ-৯)।
 * লগইন করা কাস্টমার: নিজের অর্ডারের খবর + অফার। লগইন ছাড়া: শুধু অফার।
 */
class Push
{
    public const MODULE = 'customer_app';

    /** অর্ডারের কোন স্ট্যাটাসে push — en/bn লেখা */
    public const ORDER_TEXT = [
        Order::CONFIRMED => ['Order confirmed', 'অর্ডার কনফার্ম হয়েছে', 'Your order %s is confirmed.', 'আপনার অর্ডার %s কনফার্ম হয়েছে।'],
        Order::SHIPPED => ['Order on the way', 'অর্ডার পাঠানো হয়েছে', 'Your order %s has been shipped.', 'আপনার অর্ডার %s পাঠানো হয়েছে।'],
        Order::DELIVERED => ['Order delivered', 'অর্ডার ডেলিভারি হয়েছে', 'Your order %s was delivered. Thank you!', 'আপনার অর্ডার %s ডেলিভারি হয়েছে। ধন্যবাদ!'],
        Order::CANCELLED => ['Order cancelled', 'অর্ডার বাতিল হয়েছে', 'Your order %s was cancelled.', 'আপনার অর্ডার %s বাতিল হয়েছে।'],
    ];

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    public static function hash(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /** ব্রাউজারের অনুমতি সেভ (একই endpoint আবার এলে আপডেট — লগইন করলে নিজের অ্যাকাউন্টে বাঁধা হয়) */
    public function subscribe(string $endpoint, ?string $p256dh, ?string $auth, ?User $user, ?string $locale, ?string $agent): PushSubscription
    {
        $customerId = $user?->customer()->value('id');

        return PushSubscription::updateOrCreate(['endpoint_hash' => self::hash($endpoint)], [
            'endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth,
            'user_id' => $user?->id, 'customer_id' => $customerId,
            'locale' => in_array($locale, ['en', 'bn'], true) ? $locale : null,
            'user_agent' => $agent ? mb_substr($agent, 0, 255) : null, 'failures' => 0,
        ]);
    }

    public function unsubscribe(string $endpoint): void
    {
        PushSubscription::where('endpoint_hash', self::hash($endpoint))->delete();
    }

    /** একটা ফোনে বার্তা রেখে push পাঠানো (queue — বাইরের API কল) */
    public function queue(PushSubscription $s, string $title, string $body, ?string $url = null, ?int $campaignId = null): PushMessage
    {
        $m = $s->messages()->create([
            'push_campaign_id' => $campaignId, 'title' => mb_substr($title, 0, 120),
            'body' => mb_substr($body, 0, 255), 'url' => $url ? mb_substr($url, 0, 255) : null,
        ]);
        SendPush::dispatch($s->id);

        return $m;
    }

    public function forOrder(Order $order): Collection
    {
        $userId = $order->customer?->user_id;

        return PushSubscription::query()
            ->where(fn ($q) => $q->where('customer_id', $order->customer_id)
                ->when($userId, fn ($q2) => $q2->orWhere('user_id', $userId)))
            ->get();
    }

    /** অর্ডারের স্ট্যাটাস বদলালে কাস্টমারের ফোনে (OrderStatusService থেকে) */
    public function orderStatus(Order $order, string $to): int
    {
        if (! self::on() || ! isset(self::ORDER_TEXT[$to]) || $order->isDemo()) {
            return 0;
        }
        [$tEn, $tBn, $bEn, $bBn] = self::ORDER_TEXT[$to];
        $n = 0;
        foreach ($this->forOrder($order) as $s) {
            $bn = ($s->locale ?? $order->customer?->preferred_locale) === 'bn';
            $this->queue($s, $bn ? $tBn : $tEn, sprintf($bn ? $bBn : $bEn, $order->order_no), '/account/orders/'.$order->order_no);
            $n++;
        }

        return $n;
    }

    /** অফারের push — সব ফোনে (Marketing → App & push) */
    public function campaign(string $title, string $body, ?string $url, ?User $by): PushCampaign
    {
        $c = PushCampaign::create(['title' => $title, 'body' => $body, 'url' => $url ?: null, 'created_by' => $by?->id]);
        $sent = 0;
        PushSubscription::query()->orderBy('id')->chunkById(200, function ($subs) use ($c, &$sent, $title, $body, $url) {
            foreach ($subs as $s) {
                $this->queue($s, $title, $body, $url, $c->id);
                $sent++;
            }
        });
        $c->update(['sent' => $sent]);

        return $c;
    }

    /**
     * Service worker push পেলে এখান থেকে বার্তা আনে (endpoint-এর sha256 দিয়ে — endpoint নিজে কখনো ফেরত যায় না)।
     * আনা বার্তা delivered হয়ে যায়, অফার হলে "opened" বাড়ে।
     *
     * @return array<int, array{title: string, body: string, url: ?string}>
     */
    public function inbox(string $hash): array
    {
        $s = PushSubscription::where('endpoint_hash', $hash)->first();
        if (! $s) {
            return [];
        }
        $msgs = $s->messages()->whereNull('delivered_at')->where('created_at', '>=', now()->subDays(3))
            ->orderBy('id')->limit(5)->get();
        if ($msgs->isEmpty()) {
            return [];
        }
        DB::transaction(function () use ($msgs) {
            PushMessage::whereIn('id', $msgs->pluck('id'))->update(['delivered_at' => now()]);
            foreach ($msgs->whereNotNull('push_campaign_id')->groupBy('push_campaign_id') as $cid => $g) {
                PushCampaign::whereKey($cid)->increment('opened', $g->count());
            }
        });

        return $msgs->map(fn ($m) => ['title' => $m->title, 'body' => $m->body, 'url' => $m->url])->values()->all();
    }

    /** @return array{total: int, customers: int, guests: int} */
    public function stats(): array
    {
        $total = PushSubscription::count();
        $cust = PushSubscription::whereNotNull('user_id')->count();

        return ['total' => $total, 'customers' => $cust, 'guests' => $total - $cust];
    }
}
