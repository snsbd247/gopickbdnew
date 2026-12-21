<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Services\Payment\OnlinePayments;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\MessageTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** মডিউল more_gateways (v1.34.0): SSLCommerz আর Nagad — সব বাইরের কল Http::fake */
class MoreGatewaysTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;
    private SettingsRepository $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MessageTemplateSeeder::class);
        $this->s = app(SettingsRepository::class);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
    }

    private function sslcommerz(): void
    {
        Modules::save(['more_gateways' => true]);
        $this->s->set('payment.sslcommerz.enabled', '1');
        $this->s->set('payment.sslcommerz.mode', 'sandbox');
        $this->s->set('payment.sslcommerz.store_id', 'teststore');
        $this->s->set('payment.sslcommerz.store_password', 'secretpw', encrypted: true);
    }

    /** SSLCommerz-এর উত্তর: validation-এ পরিমাণ $amount (null = পেমেন্টের আসল পরিমাণ) */
    private function fakeSsl(?float $amount = null, string $status = 'VALID'): void
    {
        Http::fake([
            'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/abc', 'sessionkey' => 'abc']),
            'sandbox.sslcommerz.com/validator/*' => function (Request $r) use ($amount, $status) {
                $p = Payment::latest('id')->first();

                return Http::response(['status' => $status, 'tran_id' => $p->gateway_payment_id, 'val_id' => $r['val_id'],
                    'amount' => (string) ($amount ?? $p->amount), 'currency_type' => 'BDT', 'currency_amount' => (string) ($amount ?? $p->amount), 'bank_tran_id' => 'BANK777']);
            },
            '*' => Http::response(['response_code' => 202, 'message_id' => 1]),
        ]);
    }

    private function checkout(string $method, string $phone = '01711000111')
    {
        return $this->postJson('/api/checkout', [
            'name' => 'Rumi', 'phone' => $phone, 'address' => 'House 9, Road 2, Dhanmondi',
            'delivery_zone_id' => $this->zone->id, 'payment_method' => $method,
            'items' => [['product_id' => Product::factory()->create(['price' => 1000])->id, 'qty' => 1]],
        ]);
    }

    public function test_gateways_stay_hidden_until_module_and_settings_are_on(): void
    {
        $this->checkout('sslcommerz')->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->assertSame(['cod', 'bkash'], array_column($this->getJson('/api/checkout/config')->json('payment_methods'), 'code'));

        Modules::save(['more_gateways' => true]); // মডিউল চালু, কিন্তু credential নেই
        $this->assertSame(['cod', 'bkash'], array_column($this->getJson('/api/checkout/config')->json('payment_methods'), 'code'));

        $this->sslcommerz();
        $this->getJson('/api/checkout/config')->assertJsonPath('payment_methods.2', ['code' => 'sslcommerz', 'enabled' => true]);
    }

    public function test_sslcommerz_full_payment_is_credited_only_after_validation(): void
    {
        $this->sslcommerz();
        $this->fakeSsl();

        $res = $this->checkout('sslcommerz')->assertCreated()->assertJsonPath('payment_url', 'https://sandbox.sslcommerz.com/EasyCheckOut/abc');
        $order = Order::where('order_no', $res->json('order_no'))->firstOrFail();
        $pay = Payment::firstOrFail();
        $this->assertSame('sslcommerz', $order->payment_method);
        $this->assertSame(['sslcommerz', 'initiated'], [$pay->method, $pay->status]);
        $this->assertEquals(1060, $pay->amount);
        $this->assertSame(0, NotificationLog::count()); // পেমেন্টের আগে কনফার্মেশন নয়
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'gwprocess') && $r['tran_id'] === $pay->gateway_payment_id
            && $r['total_amount'] === '1060.00' && $r['store_id'] === 'teststore'
            && str_ends_with($r['success_url'], '/payments/sslcommerz/return/success') && str_ends_with($r['ipn_url'], '/payments/sslcommerz/ipn'));

        $this->post('/payments/sslcommerz/return/success', ['tran_id' => $pay->gateway_payment_id, 'val_id' => 'VAL1', 'status' => 'VALID'])
            ->assertRedirectContains('/order/'.$order->order_no.'/thank-you')->assertRedirectContains('payment=success');

        $order->refresh();
        $this->assertSame(['paid', 1060.0, 0.0], [$order->payment_status, (float) $order->advance_paid, (float) $order->cod_amount]);
        $this->assertSame(['completed', 'BANK777'], [$pay->fresh()->status, $pay->fresh()->trx_id]);
        $this->assertStringContainsString('SSLCommerz payment', $order->histories()->latest('id')->value('note'));
        $this->assertSame(1, NotificationLog::where('template_key', 'order_placed')->count());

        // IPN পরে এলেও দ্বিতীয়বার জমা হয় না
        $this->post('/payments/sslcommerz/ipn', ['tran_id' => $pay->gateway_payment_id, 'val_id' => 'VAL1', 'status' => 'VALID'])->assertOk();
        $this->assertEquals(1060, $order->fresh()->advance_paid);
        $this->assertSame(1, NotificationLog::where('template_key', 'order_placed')->count());

        // থ্যাংক-ইউ পেজে বাকি নেই
        $this->getJson('/api/orders/'.$order->order_no.'/summary?t='.$order->publicToken())->assertJsonPath('data.payment_due', null)
            ->assertJsonPath('data.payment_label', 'SSLCommerz');
    }

    public function test_sslcommerz_wrong_amount_or_failed_return_is_not_credited_and_can_retry(): void
    {
        $this->sslcommerz();
        $this->fakeSsl(amount: 10);
        $order = Order::where('order_no', $this->checkout('sslcommerz')->json('order_no'))->firstOrFail();
        $pay = Payment::firstOrFail();

        // ব্রাউজারে "success" বললেও validation-এ পরিমাণ না মিললে জমা নয়
        $this->post('/payments/sslcommerz/return/success', ['tran_id' => $pay->gateway_payment_id, 'val_id' => 'VAL1'])->assertRedirectContains('payment=failed');
        $this->assertSame(['unpaid', 'failed'], [$order->fresh()->payment_status, $pay->fresh()->status]);

        $this->post('/payments/sslcommerz/return/cancel', ['tran_id' => 'NOPE'])->assertRedirectContains('payment=failed');

        // আবার পেমেন্ট → নতুন লেনদেন নম্বর
        $this->postJson('/api/orders/'.$order->order_no.'/pay?t='.$order->publicToken())->assertOk()->assertJsonPath('payment_url', 'https://sandbox.sslcommerz.com/EasyCheckOut/abc');
        $this->assertSame(2, Payment::count());
        $this->assertNotSame($pay->gateway_payment_id, Payment::latest('id')->value('gateway_payment_id'));
    }

    /** Windows-এর PHP-তে openssl.cnf না পেলে key বানানো যায় না — PHP-র সাথের ফাইলটা দেখিয়ে দেয়া */
    private function sslConfig(): array
    {
        foreach ([getenv('OPENSSL_CONF') ?: '', dirname(PHP_BINARY).'/extras/ssl/openssl.cnf', dirname(PHP_BINARY).'/../apache/conf/openssl.cnf'] as $f) {
            if ($f !== '' && is_file($f)) {
                return ['config' => $f];
            }
        }

        return [];
    }

    private function rsaKey(): \OpenSSLAsymmetricKey
    {
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + $this->sslConfig());
        if (! $k) {
            $this->markTestSkipped('OpenSSL cannot make keys on this machine (no openssl.cnf).');
        }

        return $k;
    }

    public function test_nagad_payment_with_rsa_keys(): void
    {
        $nagad = $this->rsaKey();
        $merchant = $this->rsaKey();
        openssl_pkey_export($merchant, $merchantPriv, null, $this->sslConfig());
        $nagadPub = openssl_pkey_get_details($nagad)['key'];
        $merchantPub = openssl_pkey_get_details($merchant)['key'];

        Modules::save(['more_gateways' => true]);
        $this->s->set('payment.nagad.enabled', '1');
        $this->s->set('payment.nagad.merchant_id', '683002007104225');
        // এক লাইনে পেস্ট করা key-ও চলে
        $this->s->set('payment.nagad.public_key', preg_replace('/-----[^-]+-----|\s+/', '', $nagadPub), encrypted: true);
        $this->s->set('payment.nagad.private_key', $merchantPriv, encrypted: true);

        Http::fake([
            '*/check-out/initialize/*' => function () use ($merchantPub) {
                openssl_public_encrypt(json_encode(['paymentReferenceId' => 'REF1', 'challenge' => 'CH1']), $enc, $merchantPub);

                return Http::response(['sensitiveData' => base64_encode($enc), 'signature' => 'x']);
            },
            '*/check-out/complete/REF1' => Http::response(['status' => 'Success', 'callBackUrl' => 'https://sandbox.mynagad.com/pay/REF1']),
            '*/verify/payment/REF1' => fn () => Http::response(['status' => 'Success', 'orderId' => Payment::latest('id')->value('gateway_payment_id'),
                'amount' => '1060.00', 'issuerPaymentRefNo' => 'NGD123']),
            '*' => Http::response(['response_code' => 202, 'message_id' => 1]),
        ]);

        $res = $this->checkout('nagad')->assertCreated()->assertJsonPath('payment_url', 'https://sandbox.mynagad.com/pay/REF1');
        $order = Order::where('order_no', $res->json('order_no'))->firstOrFail();
        $pay = Payment::firstOrFail();

        // initialize-এ পাঠানো তথ্য Nagad-এর key দিয়ে খোলা যায়, সই মার্চেন্টের key দিয়ে যাচাই হয়
        Http::assertSent(function (Request $r) use ($nagad, $merchantPub, $pay) {
            if (! str_contains($r->url(), '/check-out/initialize/683002007104225/'.$pay->gateway_payment_id)) {
                return false;
            }
            openssl_private_decrypt(base64_decode($r['sensitiveData']), $plain, $nagad);

            return json_decode($plain, true)['orderId'] === $pay->gateway_payment_id
                && openssl_verify($plain, base64_decode($r['signature']), $merchantPub, OPENSSL_ALGO_SHA256) === 1
                && $r->hasHeader('X-KM-Api-Version', 'v-0.2.0');
        });
        Http::assertSent(function (Request $r) use ($nagad) {
            if (! str_contains($r->url(), '/check-out/complete/REF1')) {
                return false;
            }
            openssl_private_decrypt(base64_decode($r['sensitiveData']), $plain, $nagad);
            $d = json_decode($plain, true);

            return $d['amount'] === '1060.00' && $d['challenge'] === 'CH1' && $d['currencyCode'] === '050'
                && str_ends_with($r['merchantCallbackURL'], '/payments/nagad/callback');
        });

        $this->get('/payments/nagad/callback?payment_ref_id=REF1&status=Success&order_id='.$pay->gateway_payment_id)->assertRedirectContains('payment=success');
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('NGD123', $pay->fresh()->trx_id);

        // রিফান্ড: Nagad প্যানেল থেকে দিয়ে এখানে রেকর্ড
        app(OnlinePayments::class)->markRefunded($pay->fresh(), 'NGD-REF-9', null);
        $order->refresh();
        $this->assertSame(['refunded', 0.0, 1060.0], [$order->payment_status, (float) $order->advance_paid, (float) $order->cod_amount]);
        $this->assertSame(['refunded', 'NGD-REF-9'], [$pay->fresh()->status, $pay->fresh()->refund_trx_id]);
    }

    public function test_nagad_aborted_payment_and_unpaid_orders_are_cancelled_later(): void
    {
        Modules::save(['more_gateways' => true]);
        $this->sslcommerz();
        $this->fakeSsl();
        $order = Order::where('order_no', $this->checkout('sslcommerz')->json('order_no'))->firstOrFail();

        $this->travel(3)->hours();
        $this->artisan('orders:cancel-unpaid')->assertSuccessful();
        $this->assertSame(Order::CANCELLED, $order->fresh()->status);
        $this->assertStringContainsString('online payment not completed', $order->histories()->latest('id')->value('note'));
    }

    public function test_landing_page_and_label_helpers(): void
    {
        $this->assertSame('bKash', OnlinePayments::label('bkash_pgw'));
        $this->assertSame('Nagad', OnlinePayments::label('nagad'));
        $this->assertSame(['bkash', 'sslcommerz', 'nagad'], OnlinePayments::PREPAID);
        $this->sslcommerz();
        $this->assertSame(['sslcommerz'], app(OnlinePayments::class)->methods());
    }
}
