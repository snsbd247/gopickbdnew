<?php

namespace App\Services\Payment;

use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * বিকাশ Tokenized Checkout API (PGW) — credential অ্যাডমিন সেটিংস থেকে (encrypted)।
 * ⚠️ লাইভে যাওয়ার আগে বিকাশের মার্চেন্ট ডকুমেন্টেশন অনুযায়ী base URL/ভার্শন যাচাই করতে হবে।
 */
class BkashClient
{
    public const BASE = [
        'sandbox' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout',
        'live' => 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout',
    ];

    public function __construct(private SettingsRepository $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('payment.bkash.enabled')
            && $this->settings->get('payment.bkash.app_key')
            && $this->settings->get('payment.bkash.app_secret')
            && $this->settings->get('payment.bkash.username')
            && $this->settings->get('payment.bkash.password');
    }

    private function base(): string
    {
        return self::BASE[$this->settings->get('payment.bkash.mode') === 'live' ? 'live' : 'sandbox'];
    }

    /** id_token ৫০ মিনিট ক্যাশ (বিকাশে মেয়াদ ১ ঘণ্টা) */
    public function token(): string
    {
        $key = 'bkash.token.'.md5($this->base().$this->settings->get('payment.bkash.app_key'));

        // টোকেন cache টেবিলে encrypted থাকে
        return \Illuminate\Support\Facades\Crypt::decryptString(Cache::remember($key.'.enc', now()->addMinutes(50), function () {
            $res = Http::acceptJson()->timeout(20)->withHeaders([
                'username' => $this->settings->get('payment.bkash.username'),
                'password' => $this->settings->get('payment.bkash.password'),
            ])->post($this->base().'/token/grant', [
                'app_key' => $this->settings->get('payment.bkash.app_key'),
                'app_secret' => $this->settings->get('payment.bkash.app_secret'),
            ]);

            $token = $res->json('id_token');
            if (! $res->successful() || ! $token) {
                throw new RuntimeException('bKash token grant failed: '.($res->json('statusMessage') ?? $res->json('msg') ?? $res->status()));
            }

            return \Illuminate\Support\Facades\Crypt::encryptString($token);
        }));
    }

    private function call(string $path, array $body): array
    {
        $res = Http::acceptJson()->timeout(30)->withHeaders([
            'Authorization' => $this->token(),
            'X-APP-Key' => $this->settings->get('payment.bkash.app_key'),
        ])->post($this->base().$path, $body);

        return (array) $res->json() + ['_http' => $res->status()];
    }

    public function create(float $amount, string $invoice, string $payerRef, string $callbackUrl): array
    {
        return $this->call('/create', [
            'mode' => '0011',
            'payerReference' => $payerRef,
            'callbackURL' => $callbackUrl,
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $invoice,
        ]);
    }

    public function execute(string $paymentId): array
    {
        return $this->call('/execute', ['paymentID' => $paymentId]);
    }

    public function query(string $paymentId): array
    {
        return $this->call('/payment/status', ['paymentID' => $paymentId]);
    }

    public function refund(string $paymentId, string $trxId, float $amount, string $reason): array
    {
        return $this->call('/payment/refund', [
            'paymentID' => $paymentId,
            'trxID' => $trxId,
            'amount' => number_format($amount, 2, '.', ''),
            'sku' => 'order',
            'reason' => mb_substr($reason, 0, 255),
        ]);
    }
}
