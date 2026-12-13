<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\CreateOrder;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\DeliveryZone;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/** v1.18.0: ভুল ডেলিভারি উল্টানো + Reorder (অ্যাডমিন আর কাস্টমার) */
class OrderUndoAndReorderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->admin->assignRole(User::ROLE_SUPER_ADMIN);
        app(ChartOfAccounts::class)->ensure();
    }

    private function order(?User $owner = null, ?Product $p = null): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);
        $p ??= Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 10, 'cost_price' => 600]);
        $o = app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => '0171'.random_int(1000000, 9999999), 'address' => 'Mirpur 10, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 2]],
        ], Order::SOURCE_WEBSITE);
        if ($owner) {
            $o->forceFill(['user_id' => $owner->id])->save();
        }

        return $o->fresh();
    }

    private function deliver(Order $o): Order
    {
        $s = app(OrderStatusService::class);
        $o = $s->change($o, Order::CONFIRMED);
        Shipment::create(['order_id' => $o->id, 'courier' => 'steadfast', 'consignment_id' => 'C'.$o->id, 'cod_amount' => $o->total, 'sent_at' => now()]);
        $o = $s->change($o->fresh(), Order::SHIPPED);
        Shipment::where('order_id', $o->id)->update(['is_final' => true]);

        return $s->change($o->fresh(), Order::DELIVERED);
    }

    public function test_undo_delivery_reverses_counters_and_accounting_and_can_deliver_again(): void
    {
        $o = $this->deliver($this->order());
        $ledger = app(Ledger::class);
        $sales = fn () => $ledger->balance(app(ChartOfAccounts::class)->get('sales'));
        $before = $sales();
        $this->assertGreaterThan(0, $before);
        $this->assertSame(1, $o->customer->fresh()->delivered_orders);

        $o = app(OrderStatusService::class)->undoDelivery($o, Order::SHIPPED, 'Marked by mistake', $this->admin);

        $this->assertSame(Order::SHIPPED, $o->status);
        $this->assertNull($o->fresh()->delivered_at);
        $this->assertSame(0, $o->customer->fresh()->delivered_orders);
        $this->assertSame(0.0, (float) $o->customer->fresh()->total_spent);
        $this->assertEqualsWithDelta(0.0, $sales(), 0.001);
        $this->assertFalse((bool) Shipment::where('order_id', $o->id)->first()->is_final); // কুরিয়ারের সিঙ্ক আবার চলবে
        $this->assertStringContainsString('Delivery undone: Marked by mistake', $o->histories()->latest('id')->first()->note);

        // আবার ডেলিভারি → আবার হিসাব (দুবার নয়)
        $o = app(OrderStatusService::class)->change($o->fresh(), Order::DELIVERED);
        $this->assertEqualsWithDelta($before, $sales(), 0.001);
        $this->assertSame(1, $o->customer->fresh()->delivered_orders);
        $this->assertSame(1, JournalEntry::where('source_type', $o->getMorphClass())->where('source_id', $o->id)->where('source_event', 'order.delivered')->where('is_reversed', false)->count());
    }

    public function test_undo_to_confirmed_closes_shipment_and_guards(): void
    {
        $o = $this->deliver($this->order());
        $svc = app(OrderStatusService::class);

        $o = $svc->undoDelivery($o, Order::CONFIRMED, 'Parcel never left', $this->admin);
        $this->assertSame(Order::CONFIRMED, $o->status);
        $this->assertNull($o->fresh()->shipped_at);
        $this->assertTrue((bool) Shipment::where('order_id', $o->id)->first()->is_final); // নতুন করে পাঠানো যাবে

        // ডেলিভারড না হলে উল্টানো যায় না
        $this->expectException(InvalidArgumentException::class);
        $svc->undoDelivery($o->fresh(), Order::SHIPPED, 'again', $this->admin);
    }

    public function test_undo_is_blocked_after_cod_settlement_and_only_for_managers(): void
    {
        $o = $this->deliver($this->order());
        Shipment::where('order_id', $o->id)->update(['cod_settled' => true]);
        try {
            app(OrderStatusService::class)->undoDelivery($o, Order::SHIPPED, 'x', $this->admin);
            $this->fail('should be blocked');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('settled', $e->getMessage());
        }
        Shipment::where('order_id', $o->id)->update(['cod_settled' => false]);

        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($staff);
        Livewire::test(ViewOrder::class, ['record' => $o->getRouteKey()])->assertActionHidden('undoDelivery');

        $this->actingAs($this->admin);
        Livewire::test(ViewOrder::class, ['record' => $o->getRouteKey()])
            ->assertActionVisible('undoDelivery')
            ->callAction('undoDelivery', ['to' => Order::SHIPPED, 'reason' => 'Wrong button'])
            ->assertHasNoActionErrors();
        $this->assertSame(Order::SHIPPED, $o->fresh()->status);
    }

    public function test_admin_reorder_prefills_new_order(): void
    {
        $o = $this->order();
        $this->actingAs($this->admin);

        Livewire::withQueryParams(['reorder' => $o->id])->test(CreateOrder::class)
            ->assertFormSet(['phone' => $o->phone, 'name' => 'Karim', 'admin_note' => 'Reorder of '.$o->order_no, 'delivery_zone_id' => $o->delivery_zone_id]);
        Livewire::test(ViewOrder::class, ['record' => $o->getRouteKey()])->assertActionVisible('reorder');
    }

    public function test_customer_reorder_returns_current_cart_items_and_skips_unavailable(): void
    {
        $me = User::factory()->create();
        $keep = Product::factory()->create(['price' => 500, 'sale_price' => null, 'stock' => 10]);
        $gone = Product::factory()->create(['price' => 300, 'sale_price' => null, 'stock' => 10]);
        $o = $this->order($me, $keep);
        $o->items()->create(['product_id' => $gone->id, 'product_name' => $gone->name, 'unit_price' => 300, 'qty' => 1, 'line_total' => 300]);
        $keep->update(['price' => 550]); // দাম বদলালে এখনকার দাম
        $gone->update(['status' => Product::STATUS_DRAFT]);

        $this->actingAs($me, 'sanctum')->getJson('/api/me/orders/'.$o->order_no.'/reorder')->assertOk()
            ->assertJsonPath('data.items.0.productId', $keep->id)
            ->assertJsonPath('data.items.0.price', 550)
            ->assertJsonPath('data.items.0.qty', 2)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.skipped.0', $gone->name);

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->getJson('/api/me/orders/'.$o->order_no.'/reorder')->assertNotFound();
    }

    public function test_order_page_has_copy_tracking_link_button(): void
    {
        $o = $this->order();
        Shipment::create(['order_id' => $o->id, 'courier' => 'steadfast', 'consignment_id' => '999', 'tracking_code' => 'SFR261212STABC', 'tracking_url' => 'https://steadfast.com.bd/tl/AbCdEf123', 'cod_amount' => $o->total, 'sent_at' => now()]);

        $this->actingAs($this->admin)
            ->get(\App\Filament\Resources\OrderResource::getUrl('view', ['record' => $o->getRouteKey()]))
            ->assertOk()->assertSee('SFR261212STABC')->assertSee('Copy link')
            ->assertSee('https:\/\/steadfast.com.bd\/tl\/AbCdEf123', false);
    }
}
