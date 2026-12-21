<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Services\Courier\CourierManager;
use App\Services\Courier\ECourierDriver;
use App\Services\Courier\PaperflyDriver;
use App\Services\Courier\RedxDriver;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\MessageTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** মডিউল more_couriers (v1.34.0): RedX, Paperfly, eCourier — সব বাইরের কল Http::fake */
class MoreCouriersTest extends TestCase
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

    private function order(string $phone = '01722000111'): Order
    {
        $p = Product::factory()->create(['price' => 1000, 'stock' => 10]);
        $o = app(OrderService::class)->place([
            'name' => 'Kamal', 'phone' => $phone, 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE, ['locale' => 'bn']);

        return app(OrderStatusService::class)->change($o->fresh(), Order::CONFIRMED)->fresh();
    }

    private function redx(): void
    {
        Modules::save(['more_couriers' => true]);
        $this->s->set('courier.redx.token', 'RXTOKEN', encrypted: true);
        $this->s->set('courier.redx.webhook_token', 'RXHOOK', encrypted: true);
    }

    public function test_new_couriers_are_hidden_and_blocked_while_module_is_off(): void
    {
        $this->assertArrayNotHasKey('redx', Shipment::couriers());
        $this->s->set('courier.redx.token', 'RXTOKEN', encrypted: true);
        try {
            app(CourierManager::class)->send($this->order(), 'redx', ['rx_area_id' => 5]);
            $this->fail('should be blocked');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('More couriers', $e->getMessage());
        }
        Modules::save(['more_couriers' => true]);
        $this->assertSame(['pathao', 'steadfast', 'redx', 'paperfly', 'ecourier', 'manual'], array_keys(Shipment::couriers()));
    }

    public function test_redx_booking_webhook_and_area_match(): void
    {
        $this->redx();
        Http::fake([
            'sandbox.redx.com.bd/*/areas*' => Http::response(['areas' => [['id' => 5, 'name' => 'Banani'], ['id' => 6, 'name' => 'Gulshan 1']]]),
            'sandbox.redx.com.bd/*/parcel' => Http::response(['tracking_id' => '21A427TU4BN3R']),
            '*' => Http::response(['response_code' => 202, 'message_id' => 1]),
        ]);
        $order = $this->order();

        $s = app(CourierManager::class)->send($order, 'redx', ['district' => 'Dhaka', 'upazila' => 'Gulshan', 'rx_area_id' => 5, 'rx_weight' => 1.2]);

        $this->assertSame(['redx', '21A427TU4BN3R'], [$s->courier, $s->tracking_code]);
        $this->assertSame('https://redx.com.bd/track-parcel/?trackingId=21A427TU4BN3R', $s->tracking_url);
        $this->assertSame(Order::SHIPPED, $order->fresh()->status);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/parcel') && $r->hasHeader('API-ACCESS-TOKEN', 'Bearer RXTOKEN')
            && $r['delivery_area_id'] === 5 && $r['delivery_area'] === 'Banani' && $r['parcel_weight'] === 1200
            && $r['merchant_invoice_id'] === $order->order_no && $r['cash_collection_amount'] === '1060');

        $this->postJson('/api/webhooks/courier/redx?token=WRONG', ['tracking_number' => '21A427TU4BN3R', 'status' => 'delivered'])->assertUnauthorized();
        $this->postJson('/api/webhooks/courier/redx?token=RXHOOK', ['tracking_number' => '21A427TU4BN3R', 'status' => 'delivered'])->assertOk();
        $this->assertSame(Order::DELIVERED, $order->fresh()->status);
        $this->assertTrue($s->fresh()->is_final);

        // bulk: ঠিকানার "Banani" থেকে এলাকা মেলে
        $this->assertSame(5, app(RedxDriver::class)->matchArea('Dhaka', 'Gulshan', null, 'House 4, Road 8, Banani, Dhaka'));
    }

    public function test_paperfly_booking_and_polling_to_delivered(): void
    {
        Modules::save(['more_couriers' => true]);
        foreach (['username', 'password', 'key'] as $k) {
            $this->s->set('courier.paperfly.'.$k, 'pf-'.$k, encrypted: true);
        }
        Http::fake([
            'api.paperfly.com.bd/OrderPlacement' => Http::response(['response_code' => 200, 'success' => ['message' => 'ok', 'tracking_number' => 'PF123']]),
            'api.paperfly.com.bd/API-Order-Tracking' => Http::response(['success' => ['trackingStatus' => [['Pick' => '2026-12-21', 'inTransit' => '2026-12-21', 'Delivered' => '2026-12-22']]]]),
            '*' => Http::response(['response_code' => 202, 'message_id' => 1]),
        ]);
        $order = $this->order();
        $order->update(['district' => 'Dhaka', 'upazila' => 'Gulshan']);

        $r = app(CourierManager::class)->sendMany([$order->fresh()], 'paperfly');
        $this->assertSame([$order->id], $r['ok']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/OrderPlacement') && $r->hasHeader('paperflykey', 'pf-key')
            && $r['customerDistrict'] === 'Dhaka' && $r['customerThana'] === 'Gulshan' && $r['packagePrice'] === '1060');

        $this->assertSame(1, app(CourierManager::class)->syncPending(0));
        $this->assertSame(Order::DELIVERED, $order->fresh()->status);
        $this->assertNull(PaperflyDriver::latest([]));
    }

    public function test_ecourier_booking_needs_thana_and_maps_statuses(): void
    {
        Modules::save(['more_couriers' => true]);
        foreach (['user_id', 'api_key', 'api_secret', 'package_code'] as $k) {
            $this->s->set('courier.ecourier.'.$k, 'ec-'.$k, encrypted: $k !== 'package_code');
        }
        Http::fake([
            'staging.ecourier.com.bd/api/order-place' => Http::response(['success' => true, 'message' => 'ok', 'ID' => 'ECR1234']),
            '*' => Http::response(['response_code' => 202, 'message_id' => 1]),
        ]);
        $order = $this->order();

        $r = app(CourierManager::class)->sendMany([$order->fresh()->forceFill(['address' => 'xyz'])], 'ecourier');
        $this->assertSame([], $r['ok']); // জেলা/থানা আন্দাজ করা গেল না → কারণসহ বাদ
        $this->assertStringContainsString('District / Thana', implode(' ', $r['failed']));

        $s = app(CourierManager::class)->send($order, 'ecourier', ['district' => 'Dhaka', 'upazila' => 'Gulshan', 'area' => 'Banani']);
        $this->assertSame('ECR1234', $s->consignment_id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/order-place') && $r->hasHeader('API-KEY', 'ec-api_key')
            && $r['recipient_thana'] === 'Gulshan' && $r['recipient_area'] === 'Banani' && $r['package_code'] === 'ec-package_code');

        $d = app(ECourierDriver::class);
        $this->assertSame(Order::DELIVERED, $d->mapStatus('Delivered'));
        $this->assertSame(Order::PARTIAL_DELIVERED, $d->mapStatus('Partial Delivered'));
        $this->assertSame(Order::RETURNED, $d->mapStatus('Returned to merchant'));
        $this->assertSame(Order::PROCESSING, $d->mapStatus('Out For Delivery'));
        $this->assertNull($d->mapStatus('Delivery failed'));
        $this->assertNull(app(RedxDriver::class)->mapStatus('pickup-pending'));
    }
}
