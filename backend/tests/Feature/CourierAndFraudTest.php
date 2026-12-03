<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\DeliveryZone;
use App\Models\FraudCheck;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Courier\CourierManager;
use App\Services\Fraud\FraudCheckService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class CourierAndFraudTest extends TestCase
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

    private function order(string $phone = '01722000111', string $status = Order::CONFIRMED, int $stock = 10, ?Product $p = null): Order
    {
        $p ??= Product::factory()->create(['price' => 1000, 'stock' => $stock]);
        $o = app(OrderService::class)->place([
            'name' => 'Kamal', 'phone' => $phone, 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE, ['locale' => 'bn']);
        if ($status !== Order::PENDING) {
            $o = app(OrderStatusService::class)->change($o->fresh(), Order::CONFIRMED);
        }

        return $o->fresh();
    }

    private function steadfast(): void
    {
        $this->s->set('courier.steadfast.api_key', 'K', encrypted: true);
        $this->s->set('courier.steadfast.secret_key', 'S', encrypted: true);
        $this->s->set('courier.steadfast.webhook_token', 'HOOK', encrypted: true);
    }

    private function pathao(): void
    {
        foreach (['client_id', 'client_secret', 'username', 'password'] as $k) {
            $this->s->set('courier.pathao.'.$k, 'x-'.$k, encrypted: true);
        }
        $this->s->set('courier.pathao.store_id', '777');
    }

    public function test_send_to_steadfast_marks_shipped_and_sends_tracking_message(): void
    {
        $this->steadfast();
        Http::fake(['portal.packzy.com/api/v1/create_order' => Http::response([
            'status' => 200, 'consignment' => ['consignment_id' => 1424107, 'tracking_code' => '15BAEB8A', 'status' => 'in_review'],
        ])]);
        $order = $this->order();

        $s = app(CourierManager::class)->send($order, 'steadfast');

        $this->assertSame('15BAEB8A', $s->tracking_code);
        $this->assertSame('https://steadfast.com.bd/t/15BAEB8A', $s->tracking_url);
        $this->assertEquals(1060, $s->cod_amount);
        $this->assertSame(Order::SHIPPED, $order->fresh()->status);
        Http::assertSent(fn ($r) => $r->hasHeader('Api-Key', 'K') && $r['invoice'] === $order->order_no && (float) $r['cod_amount'] === 1060.0);

        $msg = NotificationLog::where('template_key', 'order_shipped')->firstOrFail();
        $this->assertStringContainsString('15BAEB8A', $msg->message);
        $this->assertStringContainsString('Steadfast', $msg->message);
        $this->assertDatabaseHas('courier_logs', ['courier' => 'steadfast', 'action' => 'create', 'order_id' => $order->id]);
    }

    public function test_guards_unconfirmed_duplicate_and_unpaid_advance(): void
    {
        $this->steadfast();
        Http::fake(['*' => Http::response(['consignment' => ['consignment_id' => 1, 'tracking_code' => 'T1']])]);
        $mgr = app(CourierManager::class);

        $pending = $this->order('01722000112', Order::PENDING);
        try {
            $mgr->send($pending, 'steadfast');
            $this->fail('pending order was sent');
        } catch (RuntimeException) {
        }

        $o = $this->order('01722000113');
        $o->update(['requires_advance' => true]);
        $this->expectException(RuntimeException::class);
        $mgr->send($o, 'steadfast');
    }

    public function test_pathao_create_uses_oauth_token_and_location(): void
    {
        $this->pathao();
        Http::fake([
            '*/aladdin/api/v1/issue-token' => Http::response(['access_token' => 'PT', 'expires_in' => 432000]),
            '*/aladdin/api/v1/orders' => Http::response(['code' => 200, 'data' => ['consignment_id' => 'DL121224VS8TTJ', 'order_status' => 'Pending', 'delivery_fee' => 60]]),
        ]);
        $order = $this->order('01722000114');

        $s = app(CourierManager::class)->send($order, 'pathao', ['city_id' => 1, 'zone_id' => 52, 'weight' => 1]);

        $this->assertSame('DL121224VS8TTJ', $s->consignment_id);
        $this->assertEquals(60, $s->delivery_fee);
        $this->assertSame(1, $order->fresh()->pathao_city_id);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/orders') && $r->hasHeader('Authorization', 'Bearer PT')
            && $r['store_id'] === 777 && $r['recipient_city'] === 1 && $r['amount_to_collect'] === 1060);
    }

    public function test_steadfast_webhook_requires_token_and_updates_delivery(): void
    {
        $this->steadfast();
        Http::fake(['*' => Http::response(['consignment' => ['consignment_id' => 555, 'tracking_code' => 'AB12']])]);
        $order = $this->order('01722000115');
        app(CourierManager::class)->send($order, 'steadfast');

        $this->postJson('/api/webhooks/steadfast', ['consignment_id' => 555, 'status' => 'delivered'])->assertUnauthorized();
        $this->postJson('/api/webhooks/steadfast', ['consignment_id' => 555, 'status' => 'delivered'], ['Authorization' => 'Bearer HOOK'])->assertOk();

        $this->assertSame(Order::DELIVERED, $order->fresh()->status);
        $this->assertTrue(Shipment::first()->is_final);
        $this->assertSame(1, $order->customer->fresh()->delivered_orders);
    }

    public function test_polling_sync_maps_pathao_return_and_restores_stock(): void
    {
        $this->pathao();
        $p = Product::factory()->create(['price' => 1000, 'stock' => 5]);
        Http::fake([
            '*/issue-token' => Http::response(['access_token' => 'PT']),
            '*/aladdin/api/v1/orders' => Http::response(['data' => ['consignment_id' => 'C9', 'order_status' => 'Pending']]),
            '*/orders/C9/info' => Http::response(['data' => ['order_status' => 'Return', 'order_status_slug' => 'Return']]),
        ]);
        $order = $this->order('01722000116', Order::CONFIRMED, 5, $p);
        app(CourierManager::class)->send($order, 'pathao', ['city_id' => 1, 'zone_id' => 2]);
        $this->assertSame(4.0, $p->fresh()->stock);

        $this->artisan('couriers:sync')->assertSuccessful();

        $this->assertSame(Order::RETURNED, $order->fresh()->status);
        // ফেজ ১২: কুরিয়ার রিটার্ন (RTO) তৈরি হয়; মাল হাতে পেয়ে QC-র পরে স্টকে ঢোকে
        $this->assertSame(4.0, $p->fresh()->stock);
        $rto = \App\Models\ReturnRequest::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('courier_rto', $rto->type);
        app(\App\Services\Returns\ReturnService::class)->receive($rto, app(\App\Services\Inventory\StockService::class)->defaultWarehouse()->id, []);
        $this->assertSame(5.0, $p->fresh()->stock);
    }

    public function test_bulk_send_skips_ineligible_orders_with_reason(): void
    {
        $this->steadfast();
        Http::fake(['*' => Http::sequence()
            ->push(['consignment' => ['consignment_id' => 1, 'tracking_code' => 'A']])
            ->push(['consignment' => ['consignment_id' => 2, 'tracking_code' => 'B']])]);
        $a = $this->order('01722000117');
        $b = $this->order('01722000118');
        $pending = $this->order('01722000119', Order::PENDING);

        $r = app(CourierManager::class)->sendMany([$a, $b, $pending], 'steadfast');

        $this->assertCount(2, $r['ok']);
        $this->assertArrayHasKey($pending->order_no, $r['failed']);
    }

    private function history(string $phone, int $delivered, int $returned): void
    {
        for ($i = 0; $i < $delivered + $returned; $i++) {
            $o = $this->order($phone, Order::PENDING);
            $o->forceFill(['status' => $i < $delivered ? Order::DELIVERED : Order::RETURNED])->save();
        }
    }

    public function test_risky_customer_order_goes_on_hold_with_advance(): void
    {
        foreach (['enabled' => '1', 'app_key' => 'a', 'app_secret' => 'b', 'username' => 'c', 'password' => 'd'] as $k => $v) {
            $this->s->set('payment.bkash.'.$k, $v, encrypted: $k !== 'enabled');
        }
        Http::fake(['*' => Http::response(['id_token' => 'T', 'paymentID' => 'P', 'bkashURL' => 'https://x'])]);
        $this->history('01722000120', 1, 3);  // ২৫% সাকসেস
        FraudCheck::query()->delete();

        $new = $this->order('01722000120', Order::PENDING);

        $this->assertSame('risky', $new->risk_level);
        $this->assertSame(Order::ON_HOLD, $new->status);
        $this->assertTrue($new->requires_advance);
        $this->assertEquals(25, $new->fraudCheck->success_ratio);
    }

    public function test_new_and_good_customers_are_not_held(): void
    {
        $fresh = $this->order('01722000121', Order::PENDING);
        $this->assertSame('new', $fresh->risk_level);
        $this->assertSame(Order::PENDING, $fresh->status);

        $this->history('01722000122', 5, 0);
        FraudCheck::query()->delete();
        $good = $this->order('01722000122', Order::PENDING);
        $this->assertSame('safe', $good->risk_level);
        $this->assertSame(Order::PENDING, $good->status);
    }

    public function test_pathao_success_rate_is_merged_and_cached(): void
    {
        $this->pathao();
        Http::fake([
            '*/issue-token' => Http::response(['access_token' => 'PT']),
            '*/user/success' => Http::response(['data' => ['customer' => ['total_delivery' => 10, 'successful_delivery' => 9]]]),
        ]);
        $svc = app(FraudCheckService::class);

        $c = $svc->check('01722000123');
        $this->assertSame('safe', $c->risk_level);
        $this->assertEquals(90, $c->success_ratio);
        $this->assertSame(['total' => 10, 'delivered' => 9, 'returned' => 1], $c->breakdown['pathao']);

        Http::fake();
        $this->assertSame($c->id, $svc->check('01722000123')->id); // ২৪ ঘণ্টা ক্যাশ
        Http::assertNothingSent();
    }

    public function test_tracking_shows_courier_and_admin_sends_from_view_page(): void
    {
        $this->seed(RolesSeeder::class);
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->steadfast();
        Http::fake(['*' => Http::response(['consignment' => ['consignment_id' => 9, 'tracking_code' => 'ZZ9']])]);
        $order = $this->order('01722000124');

        $this->actingAs($staff);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('sendCourier', ['courier' => 'steadfast'])
            ->assertHasNoActionErrors();

        $this->postJson('/api/track', ['order_no' => $order->order_no, 'phone' => $order->phone])
            ->assertJsonPath('data.courier.name', 'Steadfast')
            ->assertJsonPath('data.courier.tracking_code', 'ZZ9')
            ->assertJsonPath('data.steps.2.done', true);
    }
}
