<?php

namespace App\Services\Marketing;

use App\Models\Order;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Facebook Conversions API (সার্ভার থেকে Purchase ইভেন্ট)।
 * ব্রাউজারের Pixel-এর সাথে একই event_id (= order_no) দেয়া হয়, তাই Facebook ডুপ্লিকেট বাদ দেয়।
 * কাস্টমারের তথ্য (ফোন, নাম) SHA-256 হ্যাশ করে পাঠানো হয় — আসল মান যায় না।
 */
class ConversionsApi
{
    public const GRAPH = 'https://graph.facebook.com/v21.0';

    /** কখন Purchase পাঠানো হবে */
    public const ON_PLACED = 'placed';
    public const ON_CONFIRMED = 'confirmed';

    public function __construct(private SettingsRepository $settings) {}

    public function enabled(): bool
    {
        return filled($this->settings->get('marketing.pixel_id')) && filled($this->settings->get('marketing.capi_token'));
    }

    public function purchaseOn(): string
    {
        return $this->settings->get('marketing.purchase_on') === self::ON_CONFIRMED ? self::ON_CONFIRMED : self::ON_PLACED;
    }

    /** ঝুঁকিপূর্ণ (ফ্রড) অর্ডারের Purchase বাদ — অ্যাড অপটিমাইজেশন যেন ভুল ডাটায় না চলে */
    public function excludeRisky(): bool
    {
        $v = $this->settings->get('marketing.exclude_risky');

        return $v === null ? true : (bool) $v;
    }

    /** শুধু ওয়েবসাইট আর ল্যান্ডিং পেজের অর্ডার (ম্যানুয়াল অর্ডারের ব্রাউজার ইভেন্ট নেই) */
    public static function tracksSource(string $source): bool
    {
        return in_array($source, [Order::SOURCE_WEBSITE, Order::SOURCE_LANDING], true);
    }

    public static function hash(?string $v): ?string
    {
        $v = $v === null ? '' : mb_strtolower(trim($v));

        return $v === '' ? null : hash('sha256', $v);
    }

    /** ০১৭… → ৮৮০১৭… (Facebook দেশের কোডসহ নম্বর চায়) */
    public static function e164(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone);

        return str_starts_with($d, '880') ? $d : '88'.$d;
    }

    public function purchasePayload(Order $order): array
    {
        $order->loadMissing('items', 'landingPage:id,slug');
        $name = preg_split('/\s+/', trim((string) $order->name), 2);
        $fbc = $order->fbc ?: ($order->fbclid ? 'fb.1.'.($order->created_at?->getTimestampMs() ?? now()->getTimestampMs()).'.'.$order->fbclid : null);
        $base = rtrim(config('app.url'), '/');

        return array_filter([
            'event_name' => 'Purchase',
            'event_time' => ($order->created_at ?? now())->getTimestamp(),
            'event_id' => $order->order_no,
            'action_source' => 'website',
            'event_source_url' => $order->landingPage ? $base.'/lp/'.$order->landingPage->slug : $base.'/checkout',
            'user_data' => array_filter([
                'ph' => [self::hash(self::e164($order->phone))],
                'em' => $order->email ? [self::hash($order->email)] : null,
                'fn' => self::hash($name[0] ?? null),
                'ln' => self::hash($name[1] ?? null),
                'country' => [self::hash('bd')],
                'external_id' => [self::hash(self::e164($order->phone))],
                'client_ip_address' => $order->ip,
                'client_user_agent' => $order->user_agent,
                'fbp' => $order->fbp,
                'fbc' => $fbc,
            ]),
            'custom_data' => [
                'currency' => 'BDT',
                'value' => (float) $order->total,
                'order_id' => $order->order_no,
                'content_type' => 'product',
                'content_ids' => $order->items->pluck('product_id')->unique()->map(fn ($id) => (string) $id)->values()->all(),
                'contents' => $order->items->map(fn ($i) => ['id' => (string) $i->product_id, 'quantity' => (int) $i->qty, 'item_price' => (float) $i->unit_price])->values()->all(),
                'num_items' => (int) $order->items->sum('qty'),
            ],
        ], fn ($v) => $v !== null);
    }

    public function sendPurchase(Order $order): void
    {
        $body = ['data' => [$this->purchasePayload($order)], 'access_token' => $this->settings->get('marketing.capi_token')];
        if ($code = $this->settings->get('marketing.capi_test_code')) {
            $body['test_event_code'] = $code;
        }

        $res = Http::asJson()->timeout(20)->post(self::GRAPH.'/'.$this->settings->get('marketing.pixel_id').'/events', $body);
        if (! $res->successful()) {
            throw new RuntimeException('Conversions API error '.$res->status().': '.mb_substr($res->body(), 0, 300));
        }
    }
}
