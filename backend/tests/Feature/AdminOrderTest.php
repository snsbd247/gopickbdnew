<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Order\OrderService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->staff->assignRole(User::ROLE_ORDER_STAFF);
    }

    private function order(array $over = []): Order
    {
        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $p = Product::factory()->create(['price' => 1000, 'stock' => 10]);

        return app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => $over['phone'] ?? '01711111111', 'address' => 'Mirpur 10, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], $over['source'] ?? Order::SOURCE_WEBSITE);
    }

    public function test_order_staff_sees_all_orders_with_sources(): void
    {
        $web = $this->order();
        $lp = $this->order(['phone' => '01811111111', 'source' => Order::SOURCE_LANDING]);

        $this->actingAs($this->staff);
        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$web, $lp])
            ->assertSee('Landing Page')
            ->assertSee('Website')
            ->set('source', Order::SOURCE_LANDING)
            ->assertCanSeeTableRecords([$lp])
            ->assertCanNotSeeTableRecords([$web]);
    }

    public function test_staff_changes_status_from_view_page_and_history_is_logged(): void
    {
        $order = $this->order();
        $this->actingAs($this->staff);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('changeStatus', ['status' => Order::CONFIRMED, 'note' => 'Called, confirmed'])
            ->assertHasNoActionErrors();

        $order->refresh();
        $this->assertSame(Order::CONFIRMED, $order->status);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id, 'to_status' => Order::CONFIRMED, 'changed_by' => $this->staff->id, 'note' => 'Called, confirmed',
        ]);
    }

    public function test_edit_recalculates_total_and_cod_amount(): void
    {
        $order = $this->order(); // subtotal 1000 + delivery 60
        $this->actingAs($this->staff);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
            ->fillForm(['delivery_charge' => 0, 'discount' => 100, 'total' => 1])
            ->call('save')
            ->assertHasNoFormErrors();

        $order->refresh();
        $this->assertEquals(900, $order->total);
        $this->assertEquals(900, $order->cod_amount);
    }

    /** মালিকের নির্দেশ (2026-12-02): সব অর্ডারে Edit খোলে; কুরিয়ারে যাওয়ার পর শুধু টাকার অংশ লক */
    public function test_shipped_order_opens_edit_with_money_locked(): void
    {
        $order = $this->order();
        $order->update(['status' => Order::SHIPPED]);

        $this->actingAs($this->staff)->get("/admin/orders/{$order->id}/edit")->assertOk()->assertSee('amounts cannot be changed');
    }

    public function test_invoice_requires_admin_and_renders_orders(): void
    {
        $order = $this->order();

        $this->get('/admin/invoices?ids='.$order->id)->assertRedirect();
        $this->actingAs(User::factory()->create(['type' => User::TYPE_CUSTOMER]))
            ->get('/admin/invoices?ids='.$order->id)->assertRedirect();

        $this->actingAs($this->staff)->get('/admin/invoices?ids='.$order->id)
            ->assertOk()->assertSee($order->order_no)->assertSee('Collect on delivery');
    }
}
