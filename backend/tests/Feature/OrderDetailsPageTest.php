<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Jobs\SendCustomSms;
use App\Models\DeliveryZone;
use App\Models\DemoRecord;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Order\OrderService;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** Order Details — মালিকের স্যাম্পল (UI.md §৩.খ) */
class OrderDetailsPageTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, MessageTemplateSeeder::class]);
        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 120, 'is_active' => true]);
        $p = Product::factory()->create(['price' => 2200, 'sku' => 'BS-1045', 'name' => ['en' => 'Cotton bed sheet', 'bn' => 'প্রিমিয়াম কটন বিছানার চাদর']]);
        $this->order = app(OrderService::class)->place([
            'name' => 'মেহজাবিন আক্তার', 'phone' => '01712345678', 'address' => 'বাড়ি: ১২, রোড: ৫, মিরপুর-১১',
            'delivery_zone_id' => $zone->id, 'note' => 'ডেলিভারির আগে ফোন করে জানাতে।',
            'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], Order::SOURCE_LANDING);
        $this->order->update(['district' => 'ঢাকা', 'upazila' => 'মিরপুর', 'area' => 'মিরপুর-১১']);

        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
    }

    private function page()
    {
        return Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()]);
    }

    public function test_page_shows_every_section_of_the_sample(): void
    {
        $this->page()
            ->assertSee(['Order Details', 'Print Invoice', 'Print Packing Slip', 'Edit Order', 'Update Status'])
            ->assertSee(['Order ID', '#'.$this->order->order_no, 'Landing Page Order', 'Order Date', 'Order Status'])
            ->assertSee(['Order Placed', 'Confirmed', 'Shipped', 'Processing', 'Delivered'])
            ->assertSee(['Customer Information', 'Order History (1)', 'মেহজাবিন আক্তার', '01712345678', 'New Customer'])
            ->assertSee(['Delivery Address', 'District:', 'Dhaka', 'Upazila:', 'Mirpur', 'মিরপুর-১১']) // v1.39.0: জেলা/থানা ইংরেজিতে, ঠিকানা কাস্টমারের লেখা
            ->assertSee(['Order Items (1)', 'Cotton bed sheet', 'SKU: BS-1045', '৳ 2,200', 'Grand Total', '৳ 2,320'])
            ->assertSee(['Remarks / Notes', 'ডেলিভারির আগে ফোন করে জানাতে।'])
            ->assertSee(['Order Summary', 'Cash on Delivery (COD)', 'Unpaid', 'Tracking Number'])
            ->assertSee(['Actions', 'Mark as Confirmed', 'Create Shipment', 'Add Note', 'Send WhatsApp', 'Send SMS', 'Cancel Order'])
            ->assertSee(['Order Timeline', 'Next: Confirmed']);
    }

    public function test_mark_next_and_status_select_change_status(): void
    {
        $this->page()->callAction('markNext');
        $this->assertSame(Order::CONFIRMED, $this->order->fresh()->status);

        // অনুমোদিত নয় এমন ধাপ (Confirmed → Processing/Delivered) হয় না — আগে কুরিয়ারে যেতে হবে
        foreach ([Order::PROCESSING, Order::DELIVERED] as $bad) {
            $this->page()->callAction('setStatus', [], ['status' => $bad]);
            $this->assertSame(Order::CONFIRMED, $this->order->fresh()->status);
        }

        $this->page()->assertSee('Mark as Shipped')->callAction('status_'.Order::SHIPPED, ['note' => null]);
        $this->assertSame(Order::SHIPPED, $this->order->fresh()->status);

        $this->page()->assertSee('Mark as Processing')->callAction('setStatus', ['note' => 'picked up'], ['status' => Order::PROCESSING]);
        $this->assertSame(Order::PROCESSING, $this->order->fresh()->status);
        $this->page()->assertSee('Mark as Delivered');
    }

    public function test_note_cancel_and_sms_actions(): void
    {
        Queue::fake();
        $this->page()->callAction('addNote', ['note' => 'কাস্টমার বিকেলে চায়']);
        $this->assertStringContainsString('কাস্টমার বিকেলে চায়', $this->order->fresh()->admin_note);

        $this->page()->callAction('sendSms', ['message' => 'আপনার অর্ডার কনফার্ম']);
        Queue::assertPushed(SendCustomSms::class, fn ($j) => $j->orderId === $this->order->id);

        $this->page()->callAction('cancelOrder', ['note' => 'customer changed mind'])->assertHasNoActionErrors();
        $this->assertSame(Order::CANCELLED, $this->order->fresh()->status);
        $this->page()->assertSee('Cancelled');
    }

    public function test_demo_orders_never_get_sms(): void
    {
        Queue::fake();
        DemoRecord::tag($this->order);
        $this->page()->callAction('sendSms', ['message' => 'hello']);
        Queue::assertNotPushed(SendCustomSms::class);
    }

    public function test_packing_slip_hides_prices_and_edit_saves_address_parts(): void
    {
        $slip = $this->get(route('admin.invoices', ['ids' => $this->order->id, 'slip' => 1, 'autoprint' => 0]))->assertOk();
        $slip->assertSee('PACKING SLIP')->assertSee('মিরপুর-১১')->assertDontSee('Grand')->assertDontSee('৳2,200');
        $this->get(route('admin.invoices', ['ids' => $this->order->id, 'autoprint' => 0]))->assertSee('INVOICE')->assertSee('৳2,200');

        Livewire::test(EditOrder::class, ['record' => $this->order->getRouteKey()])
            ->fillForm(['district' => 'Gazipur', 'upazila' => 'Tongi', 'area' => 'স্টেশন রোড'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Gazipur', 'Tongi', 'স্টেশন রোড'], [$this->order->fresh()->district, $this->order->fresh()->upazila, $this->order->fresh()->area]);
    }
}
