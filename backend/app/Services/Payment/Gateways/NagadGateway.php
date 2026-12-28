<?php

namespace App\Services\Payment\Gateways;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Nagad Payment Gateway (মার্চেন্ট চেকআউট API v-0.2.0)।
 * সেটিং: payment.nagad.{enabled, mode, merchant_id, merchant_number, public_key (Nagad-এর), private_key (মার্চেন্টের)}।
 * ধাপ: initialize (RSA-এনক্রিপ্ট করা তথ্য + সই) → complete → কাস্টমার Nagad পেজে → callback → verify API।
 * ⚠️ লাইভের আগে Nagad-এর দেয়া অফিসিয়াল ডকুমেন্ট আর key দিয়ে sandbox-এ যাচাই করতে হবে।
 */
class NagadGateway implements PaymentGateway
{
    public function __construct(private SettingsRepository $settings) {}

    public function code(): string
    {
        return 'nagad';
    }

    public function label(): string
    {
        return 'Nagad';
    }

    public function enabled(): bool
    {
        return Modules::enabled('more_gateways')
            && (bool) $this->settings->get('payment.nagad.enabled')
            && $this->settings->get('payment.nagad.merchant_id')
            && $this->settings->get('payment.nagad.public_key')
            && $this->settings->get('payment.nagad.private_key');
    }

    public function base(): string
    {
        return $this->settings->get('payment.nagad.mode') === 'live'
            ? 'https://api.mynagad.com'
            : 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0';
    }

    private function http()
    {
        return Http::acceptJson()->asJson()->timeout(30)->withHeaders([
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-IP-V4' => request()->ip() ?: '127.0.0.1',
            'X-KM-Client-Type' => 'PC_WEB',
        ]);
    }

    public function start(Payment $payment, Order $order): string
    {
        $mid = (string) $this->settings->get('payment.nagad.merchant_id');
        $orderId = (string) $payment->gateway_payment_id;
        $now = now('Asia/Dhaka')->format('YmdHis');

        // ধাপ ১: initialize
        $sensitive = json_encode(['merchantId' => $mid, 'datetime' => $now, 'orderId' => $orderId, 'challenge' => bin2hex(random_bytes(20))]);
        $res = $this->http()->post($this->base()."/api/dfs/check-out/initialize/{$mid}/{$orderId}?locale=EN", array_filter([
            'accountNumber' => $this->settings->get('payment.nagad.merchant_number') ?: null,
            'dateTime' => $now,
            'sensitiveData' => $this->encrypt($sensitive),
            'signature' => $this->sign($sensitive),
        ]));
        $init = (array) $res->json();
        if (! $res->successful() || empty($init['sensitiveData'])) {
            $payment->update(['raw' => ($payment->raw ?? []) + ['initialize' => $init]]);
            throw new RuntimeException('Nagad: '.($init['message'] ?? 'could not start payment (HTTP '.$res->status().')'));
        }
        $plain = json_decode($this->decrypt((string) $init['sensitiveData']), true) ?: [];
        if (empty($plain['paymentReferenceId']) || empty($plain['challenge'])) {
            throw new RuntimeException('Nagad: unexpected answer from initialize.');
        }

        // ধাপ ২: complete → Nagad-এর পেমেন্ট পেজের লিংক
        $sensitive = json_encode([
            'merchantId' => $mid, 'orderId' => $orderId, 'currencyCode' => '050',
            'amount' => number_format((float) $payment->amount, 2, '.', ''), 'challenge' => $plain['challenge'],
        ]);
        $res = $this->http()->post($this->base().'/api/dfs/check-out/complete/'.$plain['paymentReferenceId'], [
            'sensitiveData' => $this->encrypt($sensitive),
            'signature' => $this->sign($sensitive),
            'merchantCallbackURL' => route('payments.nagad.callback'),
            'additionalMerchantInfo' => ['order_no' => $order->order_no],
        ]);
        $done = (array) $res->json();
        $payment->update(['raw' => ($payment->raw ?? []) + ['payment_ref' => $plain['paymentReferenceId'], 'complete' => $done]]);

        if (! $res->successful() || ($done['status'] ?? null) !== 'Success' || empty($done['callBackUrl'])) {
            throw new RuntimeException('Nagad: '.($done['message'] ?? 'could not start payment'));
        }

        return (string) $done['callBackUrl'];
    }

    public function verify(Payment $payment, array $input): array
    {
        $ref = (string) ($input['payment_ref_id'] ?? '');
        if ($ref === '') {
            return ['ok' => false, 'trx_id' => null, 'amount' => null, 'raw' => ['error' => 'no payment_ref_id']];
        }

        $res = $this->http()->get($this->base().'/api/dfs/verify/payment/'.rawurlencode($ref));
        $d = (array) $res->json();
        $amount = (float) ($d['amount'] ?? 0);

        $ok = $res->successful()
            && ($d['status'] ?? null) === 'Success'
            && (string) ($d['orderId'] ?? '') === (string) $payment->gateway_payment_id
            && abs($amount - (float) $payment->amount) < 0.01;

        return ['ok' => $ok, 'trx_id' => ($d['issuerPaymentRefNo'] ?? null) ?: ($d['paymentRefId'] ?? $ref), 'amount' => $amount, 'raw' => $d];
    }

    public function recheck(Payment $payment): array
    {
        return $this->verify($payment, ['payment_ref_id' => $payment->raw['payment_ref'] ?? '']);
    }

    /** অ্যাডমিন key এক লাইনে (হেডার ছাড়া) বা PEM হিসেবে — দুটোই চলে */
    public static function pem(string $key, string $type): string
    {
        $body = preg_replace('/-----[^-]+-----|\s+/', '', $key);

        return "-----BEGIN {$type}-----\n".chunk_split($body, 64, "\n")."-----END {$type}-----\n";
    }

    /** PKCS#8 ("PRIVATE KEY") বা পুরনো PKCS#1 ("RSA PRIVATE KEY") — যেটা মেলে */
    private function privateKey()
    {
        $raw = (string) $this->settings->get('payment.nagad.private_key');

        return openssl_pkey_get_private(self::pem($raw, 'PRIVATE KEY')) ?: openssl_pkey_get_private(self::pem($raw, 'RSA PRIVATE KEY'));
    }

    private function encrypt(string $data): string
    {
        $key = openssl_pkey_get_public(self::pem((string) $this->settings->get('payment.nagad.public_key'), 'PUBLIC KEY'));
        if (! $key || ! openssl_public_encrypt($data, $out, $key, OPENSSL_PKCS1_PADDING)) {
            throw new RuntimeException('Nagad: the Nagad public key is not valid (Settings → Payment & messaging).');
        }

        return base64_encode($out);
    }

    private function decrypt(string $data): string
    {
        $key = $this->privateKey();
        if (! $key || ! openssl_private_decrypt((string) base64_decode($data), $out, $key, OPENSSL_PKCS1_PADDING)) {
            throw new RuntimeException('Nagad: could not read the answer — check your merchant private key.');
        }

        return $out;
    }

    private function sign(string $data): string
    {
        $key = $this->privateKey();
        if (! $key || ! openssl_sign($data, $sig, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Nagad: the merchant private key is not valid (Settings → Payment & messaging).');
        }

        return base64_encode($sig);
    }
}
