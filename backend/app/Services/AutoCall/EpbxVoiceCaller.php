<?php

namespace App\Services\AutoCall;

use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ePBX (epbx.bd) — মালিকের বাছাই (2026-12-19)। ডক: https://epbx.bd/docs/api
 *
 * POST {url} (ডিফল্ট `https://epbx.bd/api/v1/calls/verify`), `Authorization: Bearer <token>`।
 * ফল ePBX পাঠায় `webhook_url`-এ HTTP GET দিয়ে: status (confirmed / rejected / pressed_N / NOANSWER / BUSY / FAILED …),
 * digit — আর আমাদের বসানো `ref` (কলের id) ও `token` (ePBX webhook সই করে না, তাই নিজেদের গোপন token URL-এ)।
 */
class EpbxVoiceCaller implements VoiceCaller
{
    public const DEFAULT_URL = 'https://epbx.bd/api/v1/calls/verify';

    /** ১ বা ২ চাপার পর কাস্টমার যা শোনেন */
    public const CONFIRM_TEXT = 'ধন্যবাদ। আপনার অর্ডার কনফার্ম হয়েছে।';

    public const CANCEL_TEXT = 'ঠিক আছে। আমাদের প্রতিনিধি শিগগিরই আপনার সাথে যোগাযোগ করবেন।';

    public function __construct(private SettingsRepository $settings) {}

    public function url(): string
    {
        $u = trim((string) $this->settings->get('autocall.epbx.url'));

        return $u !== '' && str_starts_with($u, 'https://') ? $u : self::DEFAULT_URL;
    }

    /** ফল ফেরার ঠিকানা: আমাদের webhook + কলের id + গোপন token */
    public function webhookUrl(string $reference): string
    {
        return url('/api/webhooks/auto-call').'?'.http_build_query([
            'ref' => $reference,
            'token' => (string) $this->settings->get('autocall.webhook_token'),
        ]);
    }

    public function call(string $phone, string $message, string $reference): array
    {
        $token = (string) $this->settings->get('autocall.epbx.token');
        if ($token === '') {
            return ['ok' => false, 'ref' => null, 'error' => 'ePBX API token is not set'];
        }
        if ((string) $this->settings->get('autocall.webhook_token') === '') {
            return ['ok' => false, 'ref' => null, 'error' => 'Result token is not set'];
        }

        $body = array_filter([
            'phone_number' => $phone,
            'is_ivr' => true,
            'custom_text' => $message,
            'confirm_text' => self::CONFIRM_TEXT,
            'cancel_text' => self::CANCEL_TEXT,
            'ivr_timeout' => 10,
            'webhook_url' => $this->webhookUrl($reference),
            'caller_id' => trim((string) $this->settings->get('autocall.epbx.caller_id')) ?: null,
        ], fn ($v) => $v !== null);

        try {
            $res = Http::withToken($token)->acceptJson()->asJson()->timeout(20)->connectTimeout(10)->post($this->url(), $body);
        } catch (Throwable $e) {
            return ['ok' => false, 'ref' => null, 'error' => 'ePBX not reachable'];
        }

        $json = (array) $res->json();
        $status = strtolower((string) ($json['status'] ?? ''));
        if (! $res->successful() || in_array($status, ['error', 'failed', 'fail'], true) || ($json['success'] ?? true) === false) {
            $msg = is_scalar($json['message'] ?? null) ? (string) $json['message'] : '';

            return ['ok' => false, 'ref' => null, 'error' => trim('ePBX '.$res->status().' '.mb_substr($msg, 0, 160))];
        }

        // ডকে উত্তরের call id লেখা নেই — থাকলে রাখি, না থাকলে নিজেদের id দিয়ে
        $id = $json['call_id'] ?? $json['data']['call_id'] ?? $json['id'] ?? null;

        return ['ok' => true, 'ref' => is_scalar($id) && $id !== '' ? 'epbx-'.$id : 'epbx-ref-'.$reference, 'error' => null];
    }
}
