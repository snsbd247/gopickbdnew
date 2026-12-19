<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\AutoCall;
use App\Services\AutoCall\AutoCallService;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * কল সার্ভিস থেকে কলের ফল (plan.md §৯.ক)।
 * যাচাই: হেডার `X-Webhook-Token` (বা `Authorization: Bearer`) = Settings-এর গোপন token; না মিললে 401।
 * বডি: reference (আমাদের কলের id, বা সার্ভিসের call id), status (answered|no_answer|busy|failed), digit (চাপা বোতাম)।
 */
class AutoCallWebhookController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings, AutoCallService $calls): JsonResponse
    {
        $token = (string) $settings->get('autocall.webhook_token');
        $given = (string) ($request->header('X-Webhook-Token') ?: preg_replace('/^Bearer\s+/i', '', (string) $request->header('Authorization')));
        if ($token === '' || ! hash_equals($token, $given)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $ref = (string) $request->input('reference', '');
        $call = $ref === '' ? null : AutoCall::where('provider_ref', $ref)->first()
            ?? (ctype_digit($ref) ? AutoCall::whereKey((int) $ref)->whereNotNull('provider_ref')->first() : null);
        if (! $call) {
            return response()->json(['ok' => false, 'message' => 'Unknown call'], 404);
        }

        $status = strtolower((string) $request->input('status', 'answered'));
        $digit = $request->input('digit');
        $calls->result($call, in_array($status, ['answered', 'no_answer', 'busy', 'failed'], true) ? $status : 'no_answer',
            is_scalar($digit) ? (string) $digit : null);

        return response()->json(['ok' => true]);
    }
}
