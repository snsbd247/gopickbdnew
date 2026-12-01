<?php

namespace Tests\Feature;

use App\Jobs\CheckWhatsAppDelivery;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Services\Notification\NotificationService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\MessageTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PaymentAndNotificationTest extends TestCase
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

    private function enableBkash(): void
    {
        $this->s->set('payment.bkash.enabled', '1');
        $this->s->set('payment.bkash.mode', 'sandbox');
        foreach (['app_key', 'app_secret', 'username', 'password'] as $k) {
            $this->s->set('payment.bkash.'.$k, 'test-'.$k, encrypted: true);
        }
    }

    private function fakeBkash(array $execute): void
    {
        Http::fake([
            '*/token/grant' => Http::response(['id_token' => 'TOKEN']),
            '*/checkout/create' => Http::response(['paymentID' => 'PAY123', 'bkashURL' => 'https://sandbox.bka.sh/pay/PAY123', 'statusCode' => '0000']),
            '*/checkout/execute' => Http::response($execute),
            '*/payment/status' => Http::response($execute),
            '*' => Http::response(['response_code' => 202, 'message_id' => 1]),
        ]);
    }

    private function checkout(Product $p, string $method, string $phone = '01711000111')
    {
        return $this->postJson('/api/checkout', [
            'name' => 'Rumi', 'phone' => $phone, 'address' => 'House 9, Road 2, Dhanmondi',
            'delivery_zone_id' => $this->zone->id, 'payment_method' => $method,
            'items' => [['product_id' => $p->id, 'qty' => 1]],
        ]);
    }

    public function test_bkash_is_rejected_when_not_configured(): void
    {
        $this->checkout(Product::factory()->create(), 'bkash')->assertUnprocessable()->assertJsonValidationErrors('payment_method');
        $this->getJson('/api/checkout/config')->assertJsonPath('payment_methods.1.enabled', false);
    }

    public function test_full_bkash_payment_flow(): void
    {
        $this->enableBkash();
        $this->fakeBkash(['transactionStatus' => 'Completed', 'amount' => '1060.00', 'trxID' => 'TRX999']);
        $p = Product::factory()->create(['price' => 1000]);

        $res = $this->checkout($p, 'bkash')->assertCreated()->assertJsonPath('payment_url', 'https://sandbox.bka.sh/pay/PAY123');
        $order = Order::where('order_no', $res->json('order_no'))->firstOrFail();
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertSame(0, NotificationLog::count()); // পেমেন্টের আগে কনফার্মেশন নয়

        $this->get('/payments/bkash/callback?paymentID=PAY123&status=success')
            ->assertRedirectContains('/order/'.$order->order_no.'/thank-you')
            ->assertRedirectContains('payment=success');

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertEquals(1060, $order->advance_paid);
        $this->assertEquals(0, $order->cod_amount);
        $this->assertSame('TRX999', Payment::first()->trx_id);
        $this->assertSame('order_placed', NotificationLog::first()->template_key);

        // একই callback দুবার এলে আবার টাকা যোগ হয় না
        $this->get('/payments/bkash/callback?paymentID=PAY123&status=success');
        $this->assertEquals(1060, $order->fresh()->advance_paid);
    }

    public function test_amount_mismatch_is_not_accepted(): void
    {
        $this->enableBkash();
        $this->fakeBkash(['transactionStatus' => 'Completed', 'amount' => '10.00', 'trxID' => 'TRX1']);
        $res = $this->checkout(Product::factory()->create(['price' => 1000]), 'bkash')->assertCreated();

        $this->get('/payments/bkash/callback?paymentID=PAY123&status=success')->assertRedirectContains('payment=failed');

        $this->assertSame('unpaid', Order::where('order_no', $res->json('order_no'))->value('payment_status'));
        $this->assertSame(Payment::FAILED, Payment::first()->status);
    }

    public function test_cancelled_payment_and_retry(): void
    {
        $this->enableBkash();
        $this->fakeBkash(['transactionStatus' => 'Completed', 'amount' => '1060.00', 'trxID' => 'T']);
        $res = $this->checkout(Product::factory()->create(['price' => 1000]), 'bkash');

        $this->get('/payments/bkash/callback?paymentID=PAY123&status=cancel')->assertRedirectContains('payment=cancelled');
        $this->assertSame(Payment::CANCELLED, Payment::first()->status);

        $this->postJson('/api/orders/'.$res->json('order_no').'/pay?t=bad')->assertNotFound();
        Payment::query()->update(['gateway_payment_id' => 'OLD']); // নতুন paymentID-এর জায়গা
        $this->postJson('/api/orders/'.$res->json('order_no').'/pay?t='.$res->json('token'))->assertOk()->assertJsonPath('payment_url', 'https://sandbox.bka.sh/pay/PAY123');
    }

    public function test_cod_with_required_advance_takes_delivery_charge_on_bkash(): void
    {
        $this->enableBkash();
        $this->fakeBkash(['transactionStatus' => 'Completed', 'amount' => '60.00', 'trxID' => 'ADV1']);
        $p = Product::factory()->create(['price' => 1000, 'require_advance' => true]);

        $res = $this->checkout($p, 'cod')->assertCreated()->assertJsonPath('payment_url', 'https://sandbox.bka.sh/pay/PAY123');
        $this->assertEquals(60, Payment::first()->amount);
        $this->assertSame('delivery_charge', Payment::first()->purpose);

        $this->get('/payments/bkash/callback?paymentID=PAY123&status=success');
        $o = Order::where('order_no', $res->json('order_no'))->firstOrFail();
        $this->assertSame('partial', $o->payment_status);
        $this->assertEquals(60, $o->advance_paid);
        $this->assertEquals(1000, $o->cod_amount); // কুরিয়ারে বাকি ১০০০ ক্যাশ
    }

    public function test_required_advance_is_skipped_when_bkash_is_off(): void
    {
        $p = Product::factory()->create(['require_advance' => true]);

        $res = $this->checkout($p, 'cod')->assertCreated()->assertJsonPath('payment_url', null);

        $this->assertFalse((bool) Order::where('order_no', $res->json('order_no'))->value('requires_advance'));
        $this->assertSame('log', NotificationLog::first()->provider); // SMS সেট না থাকলে শুধু লগ
    }

    private function placeCod(string $phone = '01711000222'): Order
    {
        Queue::fake();
        $o = app(OrderService::class)->place([
            'name' => 'Rumi', 'phone' => $phone, 'address' => 'Road 2, Dhaka 1209', 'delivery_zone_id' => $this->zone->id,
            'items' => [['product_id' => Product::factory()->create()->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE, ['locale' => 'bn']);

        return $o;
    }

    private function enableWhatsApp(): void
    {
        $this->s->set('whatsapp.enabled', '1');
        $this->s->set('whatsapp.phone_number_id', '111');
        $this->s->set('whatsapp.access_token', 'WA_TOKEN', encrypted: true);
    }

    public function test_whatsapp_first_then_delivery_check_is_scheduled(): void
    {
        $this->enableWhatsApp();
        $order = $this->placeCod();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        app(NotificationService::class)->send($order, 'order_placed');

        $log = NotificationLog::firstOrFail();
        $this->assertSame('whatsapp', $log->channel);
        $this->assertSame('sent', $log->status);
        $this->assertSame('wamid.1', $log->provider_message_id);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/111/messages') && $r['to'] === '8801711000222' && $r['template']['name'] === 'order_placed');
        Queue::assertPushed(CheckWhatsAppDelivery::class);

        // ১০ মিনিটে delivered না এলে SMS
        (new CheckWhatsAppDelivery($log->id))->handle(app(NotificationService::class));
        $this->assertSame($log->id, NotificationLog::where('channel', 'sms')->value('fallback_of'));
    }

    public function test_number_not_on_whatsapp_falls_back_to_sms_and_is_remembered(): void
    {
        $this->enableWhatsApp();
        $order = $this->placeCod();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 131026, 'message' => 'Message undeliverable']], 400)]);

        app(NotificationService::class)->send($order, 'order_placed');

        $this->assertSame('no', Customer::first()->whatsapp_status);
        $sms = NotificationLog::where('channel', 'sms')->firstOrFail();
        $this->assertNotNull($sms->fallback_of);
        $this->assertStringContainsString($order->order_no, $sms->message);

        // পরের মেসেজে আর WhatsApp চেষ্টা নয়
        Http::fake();
        app(NotificationService::class)->send($order->fresh(), 'order_confirmed');
        Http::assertNothingSent();
    }

    public function test_sms_primary_failure_uses_backup(): void
    {
        $this->s->set('sms.primary', 'bulksmsbd');
        $this->s->set('sms.backup', 'greenweb');
        $this->s->set('sms.bulksmsbd.api_key', 'K', encrypted: true);
        $this->s->set('sms.greenweb.token', 'G', encrypted: true);
        $order = $this->placeCod();
        Http::fake([
            'bulksmsbd.net/*' => Http::response(['response_code' => 1007, 'error_message' => 'Balance low']),
            'api.greenweb.com.bd/*' => Http::response([['to' => '8801711000222', 'status' => 'SENT']]),
        ]);

        app(NotificationService::class)->send($order, 'order_placed');

        $log = NotificationLog::firstOrFail();
        $this->assertSame('sent', $log->status);
        $this->assertSame('greenweb', $log->provider);
    }

    public function test_whatsapp_webhook_verify_signature_and_status(): void
    {
        $this->s->set('whatsapp.verify_token', 'VT', encrypted: true);
        $this->s->set('whatsapp.app_secret', 'SECRET', encrypted: true);
        $order = $this->placeCod();
        $log = NotificationLog::create(['order_id' => $order->id, 'customer_id' => $order->customer_id, 'phone' => $order->phone, 'channel' => 'whatsapp', 'template_key' => 'order_placed', 'status' => 'sent', 'provider_message_id' => 'wamid.9']);

        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=VT&hub_challenge=42')->assertOk()->assertSee('42');
        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=x&hub_challenge=42')->assertForbidden();

        $body = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.9', 'status' => 'delivered']]]]]]]]);
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'], $body)->assertForbidden();
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'SECRET')], $body)->assertOk();

        $this->assertSame('delivered', $log->fresh()->status);
        $this->assertSame('yes', Customer::first()->whatsapp_status);
    }

    public function test_status_change_sends_message_and_unpaid_bkash_orders_expire(): void
    {
        $order = $this->placeCod();
        Queue::fake();
        app(OrderStatusService::class)->change($order, Order::CONFIRMED);
        Queue::assertPushed(\App\Jobs\SendOrderNotification::class, fn ($j) => $j->event === 'order_confirmed');

        $bk = $this->placeCod('01711000333');
        $bk->update(['payment_method' => 'bkash', 'created_at' => now()->subHours(3)]);
        $this->artisan('orders:cancel-unpaid')->assertSuccessful();
        $this->assertSame(Order::CANCELLED, $bk->fresh()->status);
        $this->assertSame(Order::CONFIRMED, $order->fresh()->status);
    }
}
