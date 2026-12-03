<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\CreateOrder;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\DeliveryZone;
use App\Models\IncompleteOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Order\OrderService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ManualOrderAndTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private DeliveryZone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
    }

    public function test_staff_creates_whatsapp_order_from_admin(): void
    {
        $p = Product::factory()->create(['price' => 1500, 'stock' => 5]);
        $this->actingAs($this->staff);

        Livewire::test(CreateOrder::class)
            ->fillForm([
                'source' => Order::SOURCE_WHATSAPP,
                'phone' => '+880 1799-000111',
                'name' => 'হাসান',
                'address' => 'বাসা ১২, রোড ৫, উত্তরা, ঢাকা',
                'delivery_zone_id' => $this->zone->id,
                'items' => [['product_id' => $p->id, 'qty' => 2]],
                'admin_note' => 'Customer asked for gift wrap',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $o = Order::firstOrFail();
        $this->assertSame(Order::SOURCE_WHATSAPP, $o->source);
        $this->assertSame($this->staff->id, $o->created_by);
        $this->assertSame('01799000111', $o->phone);
        $this->assertEquals(3060, $o->total);
        $this->assertSame('Customer asked for gift wrap', $o->admin_note);
        $this->assertSame(3.0, $p->fresh()->stock);
    }

    public function test_manual_order_respects_stock(): void
    {
        $p = Product::factory()->create(['stock' => 1]);
        $this->actingAs($this->staff);

        Livewire::test(CreateOrder::class)
            ->fillForm([
                'source' => Order::SOURCE_PHONE, 'phone' => '01799000222', 'name' => 'X Y', 'address' => 'Some address here',
                'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => $p->id, 'qty' => 3]],
            ])
            ->call('create');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_incomplete_order_is_prefilled_and_marked_converted(): void
    {
        $p = Product::factory()->create();
        $inc = IncompleteOrder::create(['phone' => '01799000333', 'name' => 'Lima', 'address' => 'Mymensingh sadar', 'cart' => [['product_id' => $p->id, 'qty' => 1]]]);
        $this->actingAs($this->staff);

        Livewire::withQueryParams(['incomplete' => $inc->id])->test(CreateOrder::class)
            ->assertFormSet(['phone' => '01799000333', 'name' => 'Lima'])
            ->fillForm(['delivery_zone_id' => $this->zone->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(IncompleteOrder::CONVERTED, $inc->fresh()->status);
    }

    public function test_logging_confirmed_call_confirms_order_and_assigns_staff(): void
    {
        $order = $this->placeOrder('01799000444');
        $this->actingAs($this->staff);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('logCall', ['result' => 'confirmed', 'note' => 'OK'])
            ->assertHasNoActionErrors();

        $order->refresh();
        $this->assertSame(Order::CONFIRMED, $order->status);
        $this->assertSame($this->staff->id, $order->assigned_to);
        $this->assertSame('confirmed', $order->calls()->first()->result);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('logCall', ['result' => 'no_answer']);
        $this->assertSame(Order::CONFIRMED, $order->fresh()->status); // no_answer-এ স্ট্যাটাস বদলায় না
    }

    private function placeOrder(string $phone): Order
    {
        return app(OrderService::class)->place([
            'name' => 'Track Me', 'phone' => $phone, 'address' => 'Road 7, Banani, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => Product::factory()->create()->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE);
    }

    public function test_tracking_by_order_number_and_phone(): void
    {
        $order = $this->placeOrder('01799000555');
        $order->update(['admin_note' => 'SECRET-NOTE']);

        $this->postJson('/api/track', ['order_no' => $order->order_no, 'phone' => '01799000556'])->assertUnprocessable();

        $res = $this->postJson('/api/track', ['order_no' => strtolower($order->order_no), 'phone' => '+8801799000555'])
            ->assertOk()
            ->assertJsonPath('data.steps.0.status', Order::PENDING)
            ->assertJsonPath('data.steps.0.current', true)
            ->assertJsonPath('data.steps.1.done', false);

        $this->assertStringNotContainsString('SECRET-NOTE', $res->getContent());
        $this->assertStringNotContainsString('admin_note', $res->getContent());
    }

    public function test_signed_tracking_link_and_cancelled_state(): void
    {
        $order = $this->placeOrder('01799000666');
        app(\App\Services\Order\OrderStatusService::class)->change($order, Order::CANCELLED);

        $this->getJson("/api/track/{$order->order_no}?t=bad")->assertNotFound();
        $this->getJson("/api/track/{$order->order_no}?t=".$order->publicToken())
            ->assertOk()->assertJsonPath('data.is_closed', true)->assertJsonPath('data.status', Order::CANCELLED);
    }
}
