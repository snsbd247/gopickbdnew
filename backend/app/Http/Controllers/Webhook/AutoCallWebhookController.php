<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\AutoCall;
use App\Services\AutoCall\AutoCallService;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * কল সার্ভিস থেকে কলের ফল (plan.md §৯.ক)। GET বা POST (ePBX পাঠায় GET, query-তে)।
 * যাচাই: হেডার `X-Webhook-Token` / `Authorization: Bearer`, বা query `token` = Settings-এর গোপন token; না মিললে 401।
 * কোন কল: `ref` (আমাদের কলের id — ePBX-এর webhook_url-এ বসানো) বা `reference` (id বা সার্ভিসের call id)।
 * ফল: `digit` (চাপা বোতাম) আর `status` — answered|no_answer|busy|failed, বা ePBX-এর
 * confirmed (১) / rejected (২) / pressed_N / NOANSWER / No Response / BUSY / CANCELLED / FAILED / completed।
 */
class AutoCallWebhookController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings, AutoCallService $calls): JsonResponse
    {
        $token = (string) $settings->get('autocall.webhook_token');
        $given = (string) ($request->header('X-Webhook-Token')
            ?: preg_replace('/^Bearer\s+/i', '', (string) $request->header('Authorization'))
            ?: $request->query('token', ''));
        if ($token === '' || ! hash_equals($token, $given)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        $ref = trim((string) ($request->input('ref') ?: $request->input('reference', '')));
        $call = $ref === '' ? null : (AutoCall::where('provider_ref', $ref)->first()
            ?? (ctype_digit($ref) ? AutoCall::find((int) $ref) : null));
        if (! $call) {
            return response()->json(['ok' => false, 'message' => 'Unknown call'], 404);
        }

        [$outcome, $digit] = self::parse((string) $request->input('status', ''), $request->input('digit') ?? $request->input('digit_pressed'));
        $calls->result($call, $outcome, $digit);

        return response()->json(['ok' => true]);
    }

    /** সার্ভিসের status/digit → [answered|no_answer|busy|failed, digit] */
    public static function parse(string $status, mixed $digit): array
    {
        $digit = is_scalar($digit) && preg_match('/^\d$/', trim((string) $digit)) ? trim((string) $digit) : null;
        $s = preg_replace('/[\s_\-]+/', '', strtolower(trim($status)));

        if (preg_match('/^pressed(\d)$/', $s, $m)) {
            return ['answered', $m[1]];
        }

        return match ($s) {
            'confirmed' => ['answered', $digit ?? '1'],
            'rejected' => ['answered', $digit ?? '2'],
            'answered', 'completed', '' => ['answered', $digit],
            'busy' => ['busy', null],
            'failed', 'error' => ['failed', null],
            // না ধরা, কিছু না চাপা, মাঝপথে কেটে দেওয়া → আবার কল (retries থাকলে)
            default => ['no_answer', $digit],
        };
    }
}
