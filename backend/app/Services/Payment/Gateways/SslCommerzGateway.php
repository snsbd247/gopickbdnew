<?php

namespace App\Services\Payment\Gateways;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * SSLCommerz (কার্ড, সব মোবাইল ব্যাংকিং — Rocket, Nagad, Upay ইত্যাদি, ইন্টারনেট ব্যাংকিং)।
 * সেটিং: payment.sslcommerz.{enabled, mode, store_id, store_password}।
 * পেমেন্ট "paid" হয় শুধু Validation API-তে VALID + tran_id + টাকার পরিমাণ মিললে।
 * ⚠️ লাইভের আগে SSLCommerz-এর অফিসিয়াল ডকুমেন্টেশন (developer.sslcommerz.com) দেখে ফিল্ড যাচাই করতে হবে।
 */
class SslCommerzGateway implements PaymentGateway
{
    public function __construct(private SettingsRepository $settings) {}

    public function code(): string
    {
        return 'sslcommerz';
    }

    public function label(): string
    {
        return 'SSLCommerz';
    }

    public function enabled(): bool
    {
        return Modules::enabled('more_gateways')
            && (bool) $this->settings->get('payment.sslcommerz.enabled')
            && $this->settings->get('payment.sslcommerz.store_id')
            && $this->settings->get('payment.sslcommerz.store_password');
    }

    public function base(): string
    {
        return $this->settings->get('payment.sslcommerz.mode') === 'live'
            ? 'https://securepay.sslcommerz.com'
            : 'https://sandbox.sslcommerz.com';
    }

    public function start(Payment $payment, Order $order): string
    {
        $body = [
            'store_id' => $this->settings->get('payment.sslcommerz.store_id'),
            'store_passwd' => $this->settings->get('payment.sslcommerz.store_password'),
            'total_amount' => number_format((float) $payment->amount, 2, '.', ''),
            'currency' => 'BDT',
            'tran_id' => $payment->gateway_payment_id,
            'success_url' => route('payments.sslcommerz.return', 'success'),
            'fail_url' => route('payments.sslcommerz.return', 'fail'),
            'cancel_url' => route('payments.sslcommerz.return', 'cancel'),
            'ipn_url' => route('payments.sslcommerz.ipn'),
            'cus_name' => mb_substr((string) $order->name, 0, 50),
            'cus_email' => $order->email ?: 'customer@example.com', // SSLCommerz-এ ইমেইল বাধ্যতামূলক
            'cus_add1' => mb_substr((string) $order->address, 0, 250),
            'cus_city' => $order->district ?: 'Dhaka',
            'cus_country' => 'Bangladesh',
            'cus_phone' => $order->phone,
            'shipping_method' => 'NO',
            'num_of_item' => max(1, (int) $order->items()->count()),
            'product_name' => mb_substr('Order '.$order->order_no, 0, 255),
            'product_category' => 'General',
            'product_profile' => 'general',
            'value_a' => $order->order_no,
        ];
        $res = Http::asForm()->acceptJson()->timeout(30)->post($this->base().'/gwprocess/v4/api.php', $body);
        $json = (array) $res->json();
        $payment->update(['raw' => ($payment->raw ?? []) + ['create' => array_diff_key($json, array_flip(['store_passwd']))]]);

        if (! $res->successful() || ($json['status'] ?? null) !== 'SUCCESS' || empty($json['GatewayPageURL'])) {
            throw new RuntimeException('SSLCommerz: '.($json['failedreason'] ?? 'could not start payment (HTTP '.$res->status().')'));
        }

        return (string) $json['GatewayPageURL'];
    }

    public function verify(Payment $payment, array $input): array
    {
        $valId = (string) ($input['val_id'] ?? '');
        if ($valId === '') {
            return ['ok' => false, 'trx_id' => null, 'amount' => null, 'raw' => ['error' => 'no val_id']];
        }

        $res = Http::acceptJson()->timeout(30)->get($this->base().'/validator/api/validationserverAPI.php', [
            'val_id' => $valId,
            'store_id' => $this->settings->get('payment.sslcommerz.store_id'),
            'store_passwd' => $this->settings->get('payment.sslcommerz.store_password'),
            'v' => 1,
            'format' => 'json',
        ]);
        $d = (array) $res->json();
        $amount = isset($d['currency_amount']) && ($d['currency_type'] ?? 'BDT') === 'BDT' ? (float) $d['currency_amount'] : (float) ($d['amount'] ?? 0);

        $ok = $res->successful()
            && in_array($d['status'] ?? null, ['VALID', 'VALIDATED'], true)
            && ($d['tran_id'] ?? null) === $payment->gateway_payment_id
            && abs($amount - (float) $payment->amount) < 0.01;

        return ['ok' => $ok, 'trx_id' => ($d['bank_tran_id'] ?? null) ?: $valId, 'amount' => $amount, 'raw' => $d];
    }

    /** Transaction query API: tran_id দিয়ে খোঁজ, সফল লেনদেনের val_id পেলে সাধারণ যাচাই */
    public function recheck(Payment $payment): array
    {
        $res = Http::acceptJson()->timeout(30)->get($this->base().'/validator/api/merchantTransIDvalidationAPI.php', [
            'tran_id' => $payment->gateway_payment_id,
            'store_id' => $this->settings->get('payment.sslcommerz.store_id'),
            'store_passwd' => $this->settings->get('payment.sslcommerz.store_password'),
            'format' => 'json',
        ]);
        $hit = collect((array) $res->json('element'))->first(fn ($e) => in_array($e['status'] ?? null, ['VALID', 'VALIDATED'], true) && ! empty($e['val_id']));

        return $hit ? $this->verify($payment, ['val_id' => $hit['val_id']]) : ['ok' => false, 'trx_id' => null, 'amount' => null, 'raw' => []];
    }
}
