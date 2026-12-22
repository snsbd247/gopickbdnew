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
use App\Services\Courier\SteadfastDriver;
use App\Services\Fraud\FraudCheckService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use App\Support\BdLocations;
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
        Http::fake(['portal.packzy.com/api/v1/fraud_check/*' => Http::response([]), 'portal.packzy.com/api/v1/create_order' => Http::response([
            'status' => 200, 'consignment' => ['consignment_id' => 1424107, 'tracking_code' => '15BAEB8A', 'tracking_link' => 'https://steadfast.com.bd/tl/AbC123', 'status' => 'in_review'],
        ])]);
        $order = $this->order();

        $s = app(CourierManager::class)->send($order, 'steadfast');

        $this->assertSame('15BAEB8A', $s->tracking_code);
        $this->assertSame('https://steadfast.com.bd/tl/AbC123', $s->tracking_url); // Steadfast-এর নিজের লিংক, /t/<code> নয়
        $this->assertNull(\App\Services\Courier\SteadfastDriver::trackingLink('javascript:alert(1)'));
        $this->assertNull(\App\Services\Courier\SteadfastDriver::trackingLink(null));
        $this->assertEquals(1060, $s->cod_amount);
        $this->assertSame(Order::SHIPPED, $order->fresh()->status);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->hasHeader('Api-Key', 'K') && $r['invoice'] === $order->order_no && (float) $r['cod_amount'] === 1060.0);

        $msg = NotificationLog::where('template_key', 'order_shipped')->firstOrFail();
        $this->assertStringContainsString('15BAEB8A', $msg->message);
        $this->assertStringContainsString('Steadfast', $msg->message);
        $this->assertDatabaseHas('courier_logs', ['courier' => 'steadfast', 'action' => 'create', 'order_id' => $order->id]);
    }

    /** মালিকের নিয়ম (2026-12-15): In review = Shipped, Delivery processing = Processing, তারপর Delivered */
    public function test_courier_statuses_move_the_order_to_processing_then_delivered(): void
    {
        $this->steadfast();
        $api = 'in_review';
        Http::fake([
            '*/fraud_check/*' => Http::response([]),
            '*/create_order' => Http::response(['consignment' => ['consignment_id' => 55, 'tracking_code' => 'T55', 'status' => 'in_review']]),
            '*/status_by_cid/*' => function () use (&$api) {
                return Http::response(['delivery_status' => $api]);
            },
        ]);
        $order = $this->order('01722000155');
        $mgr = app(CourierManager::class);
        $mgr->send($order, 'steadfast');
        $track = fn () => collect(app(\App\Services\Order\OrderTracking::class)->present($order->fresh())['steps'])->firstWhere('current', true)['status'];

        $mgr->syncPending(0);
        $this->assertSame(Order::SHIPPED, $order->fresh()->status);
        $this->assertSame('shipped', $track());

        $api = 'pending';
        $this->travel(1)->minutes();
        $mgr->syncPending(0);
        $this->assertSame(Order::PROCESSING, $order->fresh()->status);
        $this->assertSame('processing', $track());
        $this->assertDatabaseCount('notification_logs', $n = NotificationLog::count());

        // একই স্ট্যাটাস আবার এলে নতুন হিস্ট্রি হয় না, চেনা নয় এমন স্ট্যাটাসে বদলায় না
        $h = $order->histories()->count();
        $s = $order->shipments()->first();
        $mgr->apply($s, 'pending');
        $mgr->apply($s, 'unknown');
        $this->assertSame([$h, $n], [$order->histories()->count(), NotificationLog::count()]);

        $this->postJson('/api/webhooks/steadfast', ['consignment_id' => 55, 'status' => 'delivered'], ['Authorization' => 'Bearer HOOK'])->assertOk();
        $this->assertSame(Order::DELIVERED, $order->fresh()->status);
        $mgr->apply($s->fresh(), 'pending'); // দেরিতে আসা পুরনো খবরে পেছনে যায় না
        $this->assertSame(Order::DELIVERED, $order->fresh()->status);

        $p = app(\App\Services\Courier\PathaoDriver::class);
        $this->assertSame([null, null, Order::PROCESSING, Order::PROCESSING], array_map($p->mapStatus(...), ['Pending', 'Pickup_Requested', 'In_Transit', 'assigned-for-delivery']));
    }

    public function test_migration_moves_unsent_processing_orders_back_to_confirmed(): void
    {
        $unsent = $this->order('01722000156');
        $unsent->update(['status' => Order::PROCESSING]);
        $sent = $this->order('01722000157');
        $sent->update(['status' => Order::PROCESSING, 'shipped_at' => now()]);
        (require database_path('migrations/2026_12_15_100000_processing_after_shipped_and_hero_images.php'))->up();
        $this->assertSame([Order::CONFIRMED, Order::PROCESSING], [$unsent->fresh()->status, $sent->fresh()->status]);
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

    public function test_pathao_webhook_integration_and_signed_status_updates(): void
    {
        $this->pathao();
        $this->s->set('courier.pathao.webhook_secret', 'PSEC', encrypted: true);
        Http::fake([
            '*/issue-token' => Http::response(['access_token' => 'PT']),
            '*/aladdin/api/v1/orders' => Http::response(['data' => ['consignment_id' => 'PW1', 'order_status' => 'Pending']]),
        ]);
        $order = $this->order('01722000117');
        app(CourierManager::class)->send($order, 'pathao', ['city_id' => 1, 'zone_id' => 2]);

        // URL যাচাই: 202 + একই হেডার ফেরত, কিছু বদলায় না
        $this->postJson('/api/webhooks/pathao', ['event' => 'webhook_integration'], ['X-Pathao-Merchant-Webhook-Integration-Secret' => 'abc-123'])
            ->assertStatus(202)->assertHeader('X-Pathao-Merchant-Webhook-Integration-Secret', 'abc-123');

        // secret ছাড়া বা ভুল secret → 401, স্ট্যাটাস বদলায় না
        $this->postJson('/api/webhooks/pathao', ['event' => 'order.delivered', 'consignment_id' => 'PW1'])->assertUnauthorized();
        $this->postJson('/api/webhooks/pathao', ['event' => 'order.delivered', 'consignment_id' => 'PW1'], ['X-PATHAO-Signature' => 'nope'])->assertUnauthorized();
        $this->assertNotSame(Order::DELIVERED, $order->fresh()->status);

        // মাঝের ইভেন্ট: শুধু courier_status
        $this->postJson('/api/webhooks/pathao', ['event' => 'order.pickup-requested', 'consignment_id' => 'PW1'], ['X-PATHAO-Signature' => 'PSEC'])->assertStatus(202);
        $this->assertSame('pickup-requested', Shipment::first()->courier_status);
        $this->assertFalse((bool) Shipment::first()->is_final);

        // ইভেন্টের নাম থেকে Delivered (merchant_order_id দিয়েও খোঁজে)
        $this->postJson('/api/webhooks/pathao', ['event' => 'order.delivered', 'merchant_order_id' => $order->order_no], ['X-PATHAO-Signature' => 'PSEC'])->assertStatus(202);
        $this->assertSame(Order::DELIVERED, $order->fresh()->status);
        $this->assertTrue(Shipment::first()->is_final);
        $this->assertSame(3, \App\Models\CourierLog::where("courier", "pathao")->where("action", "webhook")->count());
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
        // নতুন অর্ডারের ফ্রড চেকও Steadfast-এ যায় — Laravel মিলে-যাওয়া সব stub চালায়, তাই sequence শুধু create_order-এ
        Http::fake(['portal.packzy.com/api/v1/create_order' => Http::sequence()
            ->push(['consignment' => ['consignment_id' => 1, 'tracking_code' => 'A']])
            ->push(['consignment' => ['consignment_id' => 2, 'tracking_code' => 'B']]),
            'portal.packzy.com/api/v1/fraud_check/*' => Http::response([])]);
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

    public function test_steadfast_and_pathao_are_both_used_for_fraud_check(): void
    {
        $this->pathao();
        $this->steadfast();
        Http::fake([
            '*/issue-token' => Http::response(['access_token' => 'PT']),
            '*/user/success' => Http::response(['data' => ['customer' => ['total_delivery' => 4, 'successful_delivery' => 1]]]),
            'portal.packzy.com/api/v1/fraud_check/score/*' => Http::response([
                'phone' => '01722000130', 'delivery_ratio' => 25, 'cancellation_ratio' => 75, 'volume_range' => '4',
                'delivered_count' => 1, 'cancelled_count' => 3, 'total_reports' => 2, 'score' => null, 'scoring_disabled' => true,
            ]),
        ]);

        $c = app(FraudCheckService::class)->check('01722000130');

        $this->assertSame(['total' => 4, 'delivered' => 1, 'returned' => 3, 'reports' => 2], $c->breakdown['steadfast']);
        $this->assertSame(['total' => 4, 'delivered' => 1, 'returned' => 3], $c->breakdown['pathao']);
        $this->assertSame(['internal' => true, 'pathao' => true, 'steadfast' => true], $c->sources_ok);
        $this->assertEquals(25, $c->success_ratio);
        $this->assertSame('risky', $c->risk_level);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/fraud_check/score/01722000130') && $r->hasHeader('Api-Key', 'K') && $r->hasHeader('Secret-Key', 'S'));
    }

    public function test_pathao_v2_rating_without_counts_is_kept_and_risky_rating_means_caution(): void
    {
        $this->pathao();
        // একটা fake-এ ক্রমানুসারে দুই উত্তর (দ্বিতীয় Http::fake দিলে প্রথম stub-ই আগে মেলে)
        Http::fake([
            '*/issue-token' => Http::response(['access_token' => 'PT']),
            '*/user/success' => Http::sequence()
                ->push(['message' => 'user success rate', 'code' => 200, 'data' => ['version' => 'v2', 'show_count' => false, 'customer_rating' => 'excellent_customer']])
                ->push(['data' => ['version' => 'v2', 'show_count' => false, 'customer_rating' => 'risky_customer']]),
        ]);
        $c = app(FraudCheckService::class)->check('01722000150');
        $this->assertSame(['total' => 0, 'delivered' => 0, 'returned' => 0, 'rating' => 'excellent_customer'], $c->breakdown['pathao']);
        $this->assertSame('new', $c->risk_level);

        $r = app(FraudCheckService::class)->check('01722000151');
        $this->assertSame('caution', $r->risk_level); // শুধু রেটিং দিয়ে risky/On hold নয়
    }

    public function test_steadfast_score_without_counts_is_estimated_and_failure_is_tolerated(): void
    {
        $this->assertSame(['total' => 50, 'delivered' => 46, 'returned' => 4, 'estimated' => true],
            SteadfastDriver::parseScore(['delivery_ratio' => 92, 'cancellation_ratio' => 7, 'volume_range' => '50+', 'delivered_count' => null, 'cancelled_count' => null]));
        $this->assertSame(['total' => 0, 'delivered' => 0, 'returned' => 0],
            SteadfastDriver::parseScore(['delivery_ratio' => null, 'volume_band' => 'none', 'volume_range' => null]));

        $this->steadfast();
        Http::fake(['*' => Http::response(['error' => 'Rate limit exceeded. You have reached your maximum allowed searches.'], 429)]);
        $c = app(FraudCheckService::class)->check('01722000131');
        $this->assertFalse($c->sources_ok['steadfast']);
        $this->assertSame('new', $c->risk_level);
    }

    public function test_order_details_shows_courier_record_automatically(): void
    {
        $this->seed(RolesSeeder::class);
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($staff);

        // ক্যাশে ফলাফল আছে, অর্ডারে লাগানো নেই → পেজ খুললেই লাগে, API কল ছাড়া, স্ট্যাটাস বদলায় না
        $order = $this->order('01722000140', Order::PENDING);
        $order->forceFill(['fraud_check_id' => null, 'risk_level' => null])->save();
        FraudCheck::query()->delete();
        FraudCheck::create([
            'phone' => '01722000140', 'total_parcels' => 10, 'delivered' => 3, 'returned' => 7, 'success_ratio' => 30,
            'breakdown' => ['internal' => ['total' => 0, 'delivered' => 0, 'returned' => 0], 'steadfast' => ['total' => 10, 'delivered' => 3, 'returned' => 7, 'reports' => 1]],
            'sources_ok' => ['internal' => true, 'steadfast' => true, 'pathao' => false], 'risk_score' => 70, 'risk_level' => 'risky', 'expires_at' => now()->addDay(),
        ]);
        Http::fake();

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee(['Courier record', 'Delivered', 'Cancelled', '30%', 'Steadfast', '3 delivered · 7 cancelled', '1 fraud report', 'Pathao', "couldn't check"], false);
        Http::assertNothingSent();
        $this->assertNotNull($order->fresh()->fraud_check_id);
        $this->assertSame(Order::PENDING, $order->fresh()->status);

        // ক্যাশ নেই → queue-তে শুধু-তথ্যের চেক (একবার)
        \Illuminate\Support\Facades\Queue::fake();
        $other = $this->order('01722000141', Order::PENDING);
        $other->forceFill(['fraud_check_id' => null])->save();
        FraudCheck::query()->delete();
        Livewire::test(ViewOrder::class, ['record' => $other->getRouteKey()])->assertSee('Checking Pathao');
        Livewire::test(ViewOrder::class, ['record' => $other->getRouteKey()]);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\RunFraudCheck::class, fn ($j) => $j->orderId === $other->id && $j->actions === false);
        $this->assertCount(1, \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\RunFraudCheck::class, fn ($j) => $j->actions === false)); // দ্বিতীয়বার খুললে আবার নয়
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

    public function test_bd_locations_list_guess_and_compose(): void
    {
        $this->assertCount(64, BdLocations::districts());
        $this->assertArrayHasKey('Mirpur', BdLocations::upazilas('Dhaka'));
        $this->assertArrayHasKey('Savar', BdLocations::upazilas('ঢাকা'));
        $this->assertSame(['district' => 'Dhaka', 'upazila' => 'Sabujbag'], BdLocations::guess('140,South Madartek, Bashabo, Sabujbag, Dhaka 1214'));
        $this->assertSame(['district' => 'Dhaka', 'upazila' => 'Mirpur'], BdLocations::guess('বাড়ি ১২, মিরপুর, ঢাকা'));
        $this->assertSame(['district' => 'Gazipur', 'upazila' => 'Tongi'], BdLocations::guess('Station road, Tongi, Gazipur'));
        $this->assertSame(['district' => null, 'upazila' => null], BdLocations::guess('House 1, Road 2'));
        $this->assertSame('House 4, Banani, Dhaka, Road 8', BdLocations::compose('House 4, Banani, Dhaka', 'Road 8', 'Banani', 'Dhaka'));
        $this->assertSame('Mirpur', BdLocations::label('মিরপুর', 'ঢাকা')); // English only (v1.39.0)

        // বানান একটু আলাদা হলেও মেলে; Pathao-র ভেতরের জোন ("lost") বাদ
        $zones = [1 => 'Manik Nagar', 2 => 'Khilkhet', 3 => 'ChawkBazar (Dhaka)', 4 => 'Bashabo', 5 => 'lost', 6 => 'Mirpur 10'];
        $this->assertSame(3, BdLocations::bestMatch('Puran dhaka chokbazar sahi mosjid', $zones));
        $this->assertSame(1, BdLocations::bestMatch('Maniknagar Notun Rasta, Dhaka 1203', $zones));
        $this->assertSame(2, BdLocations::bestMatch('Road 3, khilket, Dhaka', $zones));
        $this->assertSame(6, BdLocations::bestMatch('House 5 mirpur-10 dhaka', $zones));
        $this->assertNull(BdLocations::bestMatch('lost item road 4', $zones));
        $this->assertSame(['district' => 'Narayanganj', 'upazila' => 'Fatullah'], BdLocations::guess('Eurotex knitwear ltd,nayamati,fotullah,narayangonj'));
    }

    public function test_steadfast_popup_saves_location_and_adds_it_to_the_address(): void
    {
        $this->seed(RolesSeeder::class);
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->steadfast();
        Http::fake(['portal.packzy.com/api/v1/fraud_check/*' => Http::response([]), 'portal.packzy.com/api/v1/create_order' => Http::response(['consignment' => ['consignment_id' => 77, 'tracking_code' => 'T77', 'tracking_link' => 'https://steadfast.com.bd/tl/x']])]);
        $order = $this->order('01722000131');
        $order->update(['address' => 'House 9, South Madartek']);

        $this->actingAs($staff);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('sendCourier', ['courier' => 'steadfast', 'sf_district' => 'Dhaka', 'sf_upazila' => 'Sabujbag', 'sf_area' => 'Bashabo'])
            ->assertHasNoActionErrors();

        $o = $order->fresh();
        $this->assertSame(['Dhaka', 'Sabujbag', 'Bashabo'], [$o->district, $o->upazila, $o->area]);
        $this->assertSame(Order::SHIPPED, $o->status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/create_order') && $r['recipient_address'] === 'House 9, South Madartek, Bashabo, Sabujbag, Dhaka');
    }

    public function test_pathao_matches_district_and_thana_and_bulk_send_uses_them(): void
    {
        $this->pathao();
        Http::fake([
            '*/issue-token' => Http::response(['access_token' => 'PT']),
            '*/city-list' => Http::response(['data' => ['data' => [['city_id' => 1, 'city_name' => 'Dhaka'], ['city_id' => 2, 'city_name' => 'Chittagong']]]]),
            '*/cities/1/zone-list' => Http::response(['data' => ['data' => [['zone_id' => 10, 'zone_name' => 'Bashabo'], ['zone_id' => 11, 'zone_name' => 'Mirpur']]]]),
            '*/cities/2/zone-list' => Http::response(['data' => ['data' => [['zone_id' => 20, 'zone_name' => 'Panchlaish']]]]),
            '*/aladdin/api/v1/orders' => Http::response(['data' => ['consignment_id' => 'PB1', 'order_status' => 'Pending']]),
        ]);
        $pathao = app(\App\Services\Courier\PathaoDriver::class);
        $this->assertSame(2, $pathao->matchCity('Chattogram'));
        $this->assertSame(2, $pathao->matchCity('চট্টগ্রাম'));
        $this->assertSame(1, $pathao->matchCity('Dhaka'));

        $order = $this->order('01722000132');
        $order->update(['address' => 'House 9, Bashabo, Dhaka']);
        $loc = app(CourierManager::class)->locationDefaults($order->fresh());
        $this->assertSame(['Dhaka', 1, 10], [$loc['district'], $loc['city_id'], $loc['zone_id']]);

        $lost = $this->order('01722000133');
        $lost->update(['address' => 'House 1, Road 2']);

        $r = app(CourierManager::class)->sendMany(collect([$order->fresh(), $lost->fresh()]), 'pathao');
        $this->assertSame([$order->id], $r['ok']);
        $this->assertStringContainsString('choose District / Thana', $r['failed'][$lost->order_no]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/aladdin/api/v1/orders') && $r['recipient_city'] === 1 && $r['recipient_zone'] === 10);
        $this->assertSame([1, 10], [$order->fresh()->pathao_city_id, $order->fresh()->pathao_zone_id]);

        // Edit পেজে জেলা বদলালে পুরনো Pathao ID মুছে যায়
        $order->fresh()->update(['district' => 'Gazipur']);
        $this->assertNull($order->fresh()->pathao_city_id);

        // তালিকা রিফ্রেশ: সব জেলা + প্রতিটার থানা নতুন করে
        \App\Jobs\RefreshPathaoLocations::dispatchSync();
        $this->assertSame(2, \App\Models\PathaoLocation::where('type', 'city')->count());
        $this->assertSame(3, \App\Models\PathaoLocation::where('type', 'zone')->count());
    }
}
