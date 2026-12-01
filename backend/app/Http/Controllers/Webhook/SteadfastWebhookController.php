<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\CourierLog;
use App\Models\Shipment;
use App\Services\Courier\CourierManager;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Steadfast webhook: ডেলিভারি স্ট্যাটাস আপডেট।
 * Steadfast প্যানেলে webhook URL আর Bearer token সেট করতে হয় — token মিললেই গ্রহণ।
 */
class SteadfastWebhookController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings, CourierManager $couriers): JsonResponse
    {
        $token = (string) $settings->get('courier.steadfast.webhook_token');
        if (! $token || ! hash_equals('Bearer '.$token, (string) $request->header('Authorization'))) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 401);
        }

        CourierLog::create(['courier' => 'steadfast', 'action' => 'webhook', 'request' => $request->all(), 'http_status' => 200]);

        $cid = (string) $request->input('consignment_id');
        $status = (string) ($request->input('status') ?? $request->input('delivery_status'));
        $shipment = $cid ? Shipment::where('courier', 'steadfast')->where('consignment_id', $cid)->first() : null;

        if ($shipment && $status !== '') {
            $couriers->apply($shipment, $status);
        }

        return response()->json(['status' => 'success', 'message' => 'Webhook received']);
    }
}
