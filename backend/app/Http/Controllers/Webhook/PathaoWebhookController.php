<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\CourierLog;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Courier\CourierManager;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pathao webhook: ডেলিভারি স্ট্যাটাস সাথে সাথে আপডেট (v1.16.2)।
 * Pathao মার্চেন্ট প্যানেল → Developers API → Webhook-এ URL আর secret বসাতে হয়।
 *  - URL যোগ করার সময় Pathao `event=webhook_integration` পাঠায়: 202 + একই
 *    `X-Pathao-Merchant-Webhook-Integration-Secret` হেডার ফেরত দিতে হয় (কোনো ডেটা বদলায় না)।
 *    সেটিংসের integration secret ফেরত যায় শুধু সঠিক `X-PATHAO-Signature` থাকলে।
 *  - বাকি সব ইভেন্টে `X-PATHAO-Signature` হেডার = সেটিংসের webhook secret, না মিললে 401।
 * ⚠️ অফিসিয়াল ডক লগইনের পেছনে — ফিল্ডের নাম একাধিক রূপে পড়া হয়; সব হিট `courier_logs`-এ (action webhook)।
 */
class PathaoWebhookController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings, CourierManager $couriers): JsonResponse
    {
        $event = (string) $request->input('event', '');

        if ($event === 'webhook_integration') {
            // নিরাপত্তা: রিকোয়েস্টে যা এসেছে শুধু সেটাই ফেরত। সেটিংসের integration secret দেয়া হয় শুধু
            // যখন রিকোয়েস্টে সঠিক X-PATHAO-Signature (webhook secret) আছে — নইলে যে কেউ এই URL ডেকে secret পেয়ে যেত।
            $echo = (string) $request->header('X-Pathao-Merchant-Webhook-Integration-Secret');
            if ($echo === '' && $this->signed($request, $settings)) {
                $echo = (string) $settings->get('courier.pathao.integration_secret');
            }
            CourierLog::create(['courier' => 'pathao', 'action' => 'webhook', 'request' => ['event' => $event], 'http_status' => 202]);

            $res = response()->json(['status' => 202, 'message' => 'Webhook integration successful'], 202);

            return $echo !== '' ? $res->header('X-Pathao-Merchant-Webhook-Integration-Secret', $echo) : $res;
        }

        if (! $this->signed($request, $settings)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 401);
        }

        CourierLog::create(['courier' => 'pathao', 'action' => 'webhook', 'request' => $request->all(), 'http_status' => 202]);

        $shipment = $this->shipment((string) $request->input('consignment_id'), (string) $request->input('merchant_order_id'));
        $raw = (string) ($request->input('order_status_slug') ?? $request->input('order_status')
            ?? ($event !== '' ? Str::after($event, 'order.') : ''));

        if ($shipment && $raw !== '') {
            $couriers->apply($shipment, $raw);
        }

        return response()->json(['status' => 202, 'message' => 'Webhook received'], 202);
    }

    /** `X-PATHAO-Signature` হেডার = সেটিংসের webhook secret (খালি secret = কখনো নয়) */
    private function signed(Request $request, SettingsRepository $settings): bool
    {
        $secret = (string) $settings->get('courier.pathao.webhook_secret');

        return $secret !== '' && hash_equals($secret, (string) $request->header('X-PATHAO-Signature'));
    }

    private function shipment(string $cid, string $orderNo): ?Shipment
    {
        if ($cid !== '' && $s = Shipment::where('courier', 'pathao')->where('consignment_id', $cid)->first()) {
            return $s;
        }
        $orderId = $orderNo !== '' ? Order::where('order_no', $orderNo)->value('id') : null;

        return $orderId ? Shipment::where('courier', 'pathao')->where('order_id', $orderId)->latest('id')->first() : null;
    }
}
