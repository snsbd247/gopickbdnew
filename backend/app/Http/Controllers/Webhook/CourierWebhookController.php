<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\CourierLog;
use App\Models\Shipment;
use App\Services\Courier\CourierManager;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * মডিউল more_couriers-এর webhook (এখন RedX): `/api/webhooks/courier/redx?token=<courier.redx.webhook_token>`।
 * token সেটিং পেজ নিজে বানায়; RedX প্যানেলে পুরো URL দিতে হয়।
 */
class CourierWebhookController extends Controller
{
    public function __invoke(Request $request, string $courier, SettingsRepository $settings, CourierManager $couriers): JsonResponse
    {
        $token = (string) $settings->get("courier.{$courier}.webhook_token");
        if (! Modules::enabled('more_couriers') || ! $token || ! hash_equals($token, (string) $request->query('token'))) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 401);
        }

        CourierLog::create(['courier' => $courier, 'action' => 'webhook', 'request' => $request->except('token'), 'http_status' => 200]);

        // RedX: tracking_number + status
        $id = (string) ($request->input('tracking_number') ?? $request->input('tracking_id') ?? '');
        $status = (string) ($request->input('status') ?? '');
        $shipment = $id !== '' ? Shipment::where('courier', $courier)->where('consignment_id', $id)->first() : null;
        if ($shipment && $status !== '') {
            $couriers->apply($shipment, $status);
        }

        return response()->json(['status' => 'success']);
    }
}
