<?php

namespace Tests\Feature;

use App\Models\BlockedEntry;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Services\Order\OrderStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $dhaka;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dhaka = DeliveryZone::create(['name' => ['en' => 'Inside Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 70, 'free_above' => 5000, 'is_active' => true]);
    }

    private function payload(array $items, array $extra = []): array
    {
        return array_merge([
            'name' => 'Rahim Uddin',
            'phone' => '01712345678',
            'address' => 'House 1, Road 2, Dhanmondi, Dhaka',
            'delivery_zone_id' => $this->dhaka->id,
            'payment_method' => 'cod',
            'items' => $items,
        ], $extra);
    }

    public function test_guest_places_cod_order_with_server_side_prices(): void
    {
        $p = Product::factory()->create(['price' => 1600, 'sale_price' => 1280, 'stock' => 5]);

        $res = $this->postJson('/api/checkout', $this->payload([
            ['product_id' => $p->id, 'qty' => 2, 'price' => 1], // ক্লায়েন্টের দাম উপেক্ষা হবে
        ]))->assertCreated();

        $order = Order::where('order_no', $res->json('order_no'))->firstOrFail();
        $this->assertMatchesRegularExpression('/^ORD-\d{6}-1$/', $order->order_no);
        $this->assertSame(Order::SOURCE_WEBSITE, $order->source);
        $this->assertSame(Order::PENDING, $order->status);
        $this->assertEquals(2560, $order->subtotal);
        $this->assertEquals(70, $order->delivery_charge);
        $this->assertEquals(2630, $order->total);
        $this->assertEquals(2630, $order->cod_amount);
        $this->assertSame(3.0, $p->fresh()->stock); // স্টক কমেছে
        $this->assertSame(1, Customer::where('phone', '01712345678')->value('total_orders'));
        $this->assertCount(1, $order->histories);
    }

    public function test_phone_is_normalized_from_international_format(): void
    {
        $p = Product::factory()->create();

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]], ['phone' => '+880 1712-345678']))->assertCreated();

        $this->assertDatabaseHas('orders', ['phone' => '01712345678']);
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $p = Product::factory()->create();

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]], ['phone' => '01212345678']))
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_out_of_stock_is_rejected_and_nothing_is_saved(): void
    {
        $p = Product::factory()->create(['stock' => 1]);

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 2]]))
            ->assertUnprocessable()->assertJsonValidationErrors('items.0');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1.0, $p->fresh()->stock);
    }

    public function test_variant_product_requires_a_valid_variant_and_uses_its_stock(): void
    {
        $p = Product::factory()->create(['has_variants' => true, 'price' => 1000, 'stock' => 0]);
        $v = $p->variants()->create(['options' => ['size' => 'XL'], 'price' => 1200, 'stock' => 3]);
        $other = Product::factory()->create(['has_variants' => true]);
        $foreign = $other->variants()->create(['options' => ['size' => 'S'], 'stock' => 3]);

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]]))->assertUnprocessable();
        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'variant_id' => $foreign->id, 'qty' => 1]]))->assertUnprocessable();

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'variant_id' => $v->id, 'qty' => 2]]))->assertCreated();
        $this->assertSame(1.0, $v->fresh()->stock);
        $this->assertDatabaseHas('order_items', ['product_variant_id' => $v->id, 'unit_price' => 1200, 'variant_label' => 'XL']);
    }

    public function test_draft_product_cannot_be_ordered(): void
    {
        $p = Product::factory()->draft()->create();

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]]))->assertUnprocessable();
    }

    public function test_inactive_zone_blocks_checkout(): void
    {
        $p = Product::factory()->create();
        $this->dhaka->update(['is_active' => false]);

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]]))
            ->assertUnprocessable()->assertJsonValidationErrors('delivery_zone_id');
    }

    public function test_free_delivery_above_threshold(): void
    {
        $p = Product::factory()->create(['price' => 2600]);

        $this->postJson('/api/cart/quote', ['items' => [['product_id' => $p->id, 'qty' => 2]], 'delivery_zone_id' => $this->dhaka->id])
            ->assertOk()->assertJsonPath('delivery_charge', 0)->assertJsonPath('total', 5200);
    }

    public function test_coupon_percent_with_cap_and_min_order(): void
    {
        $p = Product::factory()->create(['price' => 4000, 'stock' => 10]);
        Coupon::create(['code' => 'save10', 'type' => 'percent', 'value' => 10, 'max_discount' => 300, 'min_order' => 1000]);

        $this->postJson('/api/cart/quote', ['items' => [['product_id' => $p->id, 'qty' => 1]], 'delivery_zone_id' => $this->dhaka->id, 'coupon' => 'SAVE10'])
            ->assertJsonPath('discount', 300)->assertJsonPath('total', 3770);

        $cheap = Product::factory()->create(['price' => 500]);
        $this->postJson('/api/cart/quote', ['items' => [['product_id' => $cheap->id, 'qty' => 1]], 'coupon' => 'SAVE10'])
            ->assertJsonPath('discount', 0)->assertJsonStructure(['errors' => ['coupon']]);

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]], ['coupon' => 'save10']))->assertCreated();
        $this->assertSame(1, Coupon::first()->used_count);
    }

    public function test_blocked_phone_and_blocked_customer_cannot_order(): void
    {
        $p = Product::factory()->create();
        BlockedEntry::create(['type' => 'phone', 'value' => '01712345678']);

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]]))
            ->assertUnprocessable()->assertJsonValidationErrors('phone');

        Customer::create(['name' => 'X', 'phone' => '01812345678', 'is_blocked' => true]);
        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]], ['phone' => '01812345678']))
            ->assertUnprocessable();
    }

    public function test_second_order_from_same_phone_is_flagged_duplicate(): void
    {
        $p = Product::factory()->create(['stock' => 10]);

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]]))->assertCreated();
        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]]))->assertCreated();

        $this->assertEquals([false, true], Order::orderBy('id')->pluck('is_duplicate_suspect')->all());
        $this->assertSame(['ORD-'.now()->format('ymd').'-1', 'ORD-'.now()->format('ymd').'-2'], Order::orderBy('id')->pluck('order_no')->all());

        // সামনে শূন্য নেই, তাই সংখ্যা হিসেবে পরেরটা: পুরনো -0009 আর -10 থাকলে → -11 (লেখা হিসেবে "-9" বড় দেখাত)
        $day = 'ORD-'.now()->format('ymd').'-';
        Order::query()->latest('id')->first()->forceFill(['order_no' => $day.'0009'])->save();
        Order::query()->oldest('id')->first()->forceFill(['order_no' => $day.'10'])->save();
        $this->assertSame($day.'11', \Illuminate\Support\Facades\DB::transaction(fn () => app(\App\Services\Order\OrderNumberGenerator::class)->next()));
    }

    public function test_honeypot_rejects_bots(): void
    {
        $p = Product::factory()->create();

        $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]], ['website' => 'http://spam']))
            ->assertUnprocessable();
    }

    public function test_summary_requires_valid_token(): void
    {
        $p = Product::factory()->create();
        $res = $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]]))->assertCreated();
        $no = $res->json('order_no');

        $this->getJson("/api/orders/{$no}/summary?t=wrong")->assertNotFound();
        $this->getJson("/api/orders/{$no}/summary?t=".$res->json('token'))
            ->assertOk()->assertJsonPath('data.order_no', $no)->assertJsonCount(1, 'data.items');
    }

    public function test_cancel_restores_stock_once_and_invalid_transitions_fail(): void
    {
        $p = Product::factory()->create(['stock' => 5]);
        $no = $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 2]]))->json('order_no');
        $order = Order::where('order_no', $no)->firstOrFail();
        $svc = app(OrderStatusService::class);

        $this->assertSame(3.0, $p->fresh()->stock);

        $svc->change($order, Order::CANCELLED, 'customer changed mind');
        $this->assertSame(5.0, $p->fresh()->stock);
        $this->assertSame(1, $order->customer->fresh()->cancelled_orders);

        $this->expectException(InvalidArgumentException::class);
        $svc->change($order->fresh(), Order::CONFIRMED);
    }

    public function test_full_lifecycle_updates_timestamps_and_customer_stats(): void
    {
        $p = Product::factory()->create(['price' => 1000, 'stock' => 5]);
        $no = $this->postJson('/api/checkout', $this->payload([['product_id' => $p->id, 'qty' => 1]]))->json('order_no');
        $order = Order::where('order_no', $no)->firstOrFail();
        $svc = app(OrderStatusService::class);

        foreach ([Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED] as $s) {
            $order = $svc->change($order, $s);
        }

        $this->assertNotNull($order->confirmed_at);
        $this->assertNotNull($order->shipped_at);
        $this->assertNotNull($order->delivered_at);
        $this->assertEquals(1070, $order->customer->fresh()->total_spent);
        $this->assertSame(4.0, $p->fresh()->stock); // ডেলিভারিতে স্টক ফেরত আসে না
        $this->assertCount(4, $order->histories()->get());
    }
}
