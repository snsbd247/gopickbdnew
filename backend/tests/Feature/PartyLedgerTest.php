<?php

namespace Tests\Feature;

use App\Filament\Pages\Ledgers\CustomerLedger;
use App\Filament\Pages\Ledgers\SupplierLedger;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\PurchaseService;
use App\Services\Ledger\PartyLedger;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** মালিকের অনুরোধ (2026-12-03): কাস্টমার লেজার আর সাপ্লায়ার লেজার */
class PartyLedgerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);

        return $u;
    }

    public function test_supplier_ledger_shows_bills_payments_and_due(): void
    {
        $s = Supplier::create(['name' => 'Tangail Weavers']);
        $p = Product::factory()->create(['stock' => 0]);
        $svc = app(PurchaseService::class);
        $po = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $s->id, 'purchase_date' => now(), 'status' => Purchase::ORDERED]);
        $po->items()->create(['product_id' => $p->id, 'description' => 'Sheets', 'qty' => 10, 'unit_cost' => 500, 'line_total' => 5000]);
        $svc->recalc($po);
        $svc->receive($po);
        $svc->pay($po->fresh(), 2000);
        // পুরনো ডাটা: আলাদা পেমেন্ট লাইন ছাড়াই paid বাড়ানো
        $old = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $s->id, 'purchase_date' => now()->subMonths(2),
            'status' => Purchase::RECEIVED, 'received_at' => now()->subMonths(2), 'total' => 1000, 'paid' => 400]);
        // Draft পারচেজ বিল হিসেবে ধরা হয় না
        Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $s->id, 'purchase_date' => now(), 'status' => Purchase::DRAFT, 'total' => 9999]);

        $d = app(PartyLedger::class)->supplier($s, now()->startOfMonth()->toDateString(), now()->toDateString());
        $this->assertEquals(600, $d['opening']);          // 1000 − 400
        $this->assertEquals(5000, $d['credit']);
        $this->assertEquals(2000, $d['debit']);
        $this->assertEquals(3600, $d['closing']);         // 600 + 5000 − 2000
        $this->assertEquals($s->fresh()->due(), $d['closing']);

        $this->actingAs($this->admin());
        Livewire::test(SupplierLedger::class, ['party' => $s->id])
            ->set('party', $s->id)->call('preset', 'all')
            ->assertSee(['Tangail Weavers', $old->purchase_no, 'Paid with purchase', '৳3,600.00', 'You owe the supplier']);
    }

    public function test_customer_ledger_tracks_orders_collections_and_cancellations(): void
    {
        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $p = Product::factory()->create(['price' => 1000, 'stock' => 10]);
        $place = fn () => app(OrderService::class)->place([
            'name' => 'Rakib', 'phone' => '01811000111', 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE);
        $a = $place();
        $b = $place();
        $c = $place();
        $st = app(OrderStatusService::class);
        foreach ([Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED] as $to) {
            $st->change($a->fresh(), $to);
        }
        $st->change($b->fresh(), Order::CANCELLED);

        $d = app(PartyLedger::class)->customer($a->customer, now()->startOfYear()->toDateString(), now()->toDateString());
        // a: বিল + ডেলিভারিতে আদায় = 0; b: বিল + বাতিল = 0; c: এখনো বাকি 1060
        $this->assertEquals(1060, $d['closing']);
        $this->assertEquals(3180, $d['debit']);
        $this->assertEquals(2120, $d['credit']);

        $this->actingAs($this->admin());
        Livewire::test(CustomerLedger::class)
            ->set('find', '01811000111')->assertSet('party', $a->customer_id)
            ->assertSee([$c->order_no, 'Collected on delivery', 'Order cancelled', 'Customer owes you']);
        $this->get(CustomerLedger::getUrl(['party' => $a->customer_id]))->assertOk();
    }
}
