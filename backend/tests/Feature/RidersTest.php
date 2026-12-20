<?php

namespace Tests\Feature;

use App\Filament\Pages\Rider\MyDeliveries;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\RiderResource;
use App\Filament\Resources\RiderResource\Pages\ListRiders;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Courier\CourierManager;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Rider\Riders;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Own delivery riders (মডিউল riders, মালিক 2026-12-20 "৩টা একসাথে") */
class RidersTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;

    private User $mgr;

    private User $rider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->rider = User::factory()->create(['type' => User::TYPE_ADMIN, 'name' => 'Rafiq Rider', 'phone' => '01911222333']);
        $this->rider->assignRole(User::ROLE_RIDER);
    }

    private function order(string $phone = '01722000111'): Order
    {
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 10]);
        $o = app(OrderService::class)->place(['name' => 'Kamal', 'phone' => $phone, 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]]], Order::SOURCE_WEBSITE);

        return app(OrderStatusService::class)->change($o->fresh(), Order::CONFIRMED)->fresh();
    }

    public function test_rider_delivers_and_office_receives_cash(): void
    {
        $o1 = $this->order();
        // মডিউল বন্ধ: রাইডারকে দেয়া যায় না, পাতা বন্ধ
        try {
            app(CourierManager::class)->send($o1, Shipment::RIDER, ['rider_id' => $this->rider->id], $this->mgr);
            $this->fail('Rider send worked with the module off');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('turned off', $e->getMessage());
        }
        $this->actingAs($this->mgr, 'web')->get(RiderResource::getUrl())->assertForbidden();

        Modules::save(['riders' => true]);
        app(SettingsRepository::class)->set(Riders::FEE, '50');
        $o2 = $this->order('01722000222');
        $s1 = app(CourierManager::class)->send($o1, Shipment::RIDER, ['rider_id' => $this->rider->id, 'note' => 'Call before'], $this->mgr);
        $s2 = app(CourierManager::class)->send($o2, Shipment::RIDER, ['rider_id' => $this->rider->id], $this->mgr);
        $this->assertSame(Order::SHIPPED, $o1->fresh()->status);
        $this->assertSame('Rider Rafiq Rider', $s1->fresh()->courierLabel());
        $this->assertEquals(50, $s1->delivery_fee);
        $this->assertEquals(1060, $s1->cod_amount);

        // রাইডারের পাতা: শুধু নিজের পার্সেল; Orders খুলতে পারে না; লগইনের পরে সোজা নিজের পাতায়
        $this->actingAs($this->rider, 'web')->get(MyDeliveries::getUrl())->assertOk()->assertSee([$o1->order_no, $o2->order_no, 'Collect']);
        $this->actingAs($this->rider, 'web')->get(OrderResource::getUrl())->assertForbidden();
        $this->actingAs($this->rider, 'web')->get('/admin')->assertRedirect(MyDeliveries::getUrl());
        $this->actingAs($this->mgr, 'web')->get(MyDeliveries::getUrl())->assertForbidden();

        $lw = Livewire::actingAs($this->rider, 'web')->test(MyDeliveries::class);
        $lw->callAction('failed', ['reason' => 'Customer not at home', 'more' => 'Come at 5pm'], ['id' => $s1->id])->assertHasNoActionErrors();
        $this->assertSame(1, $s1->fresh()->attempts);
        $this->assertSame(Order::SHIPPED, $o1->fresh()->status);
        $lw->callAction('delivered', [], ['id' => $s1->id]);
        $lw->callAction('returned', ['reason' => 'Refused'], ['id' => $s2->id]);
        $this->assertSame(Order::DELIVERED, $o1->fresh()->status);
        $this->assertTrue($s1->fresh()->is_final);
        $this->assertSame(Order::RETURNED, $o2->fresh()->status);

        // অন্য রাইডার অন্যের পার্সেল ছুঁতে পারে না
        $other = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $other->assignRole(User::ROLE_RIDER);
        $o3 = $this->order('01722000333');
        $s3 = app(CourierManager::class)->send($o3, Shipment::RIDER, ['rider_id' => $this->rider->id], $this->mgr);
        try {
            app(Riders::class)->delivered($s3, $other);
            $this->fail('Another rider marked the parcel');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('another rider', $e->getMessage());
        }

        // টাকা জমা: COD − ফি; হিসাবে বিকাশে ১০১০, কুরিয়ার চার্জ ৫০, কুরিয়ারের পাওনা শূন্য
        $this->assertEquals(1010, Riders::cashInHand($this->rider->id));
        $this->actingAs($this->mgr, 'web')->get(RiderResource::getUrl())->assertOk()->assertSee(['Riders', 'Rafiq Rider', 'Cash with riders']);
        Livewire::actingAs($this->mgr, 'web')->test(ListRiders::class)
            ->callTableAction('receive', $this->rider, ['shipments' => [(string) $s1->id], 'method' => 'bkash', 'note' => 'Evening'])
            ->assertHasNoTableActionErrors();
        $s1->refresh();
        $this->assertTrue($s1->cod_settled);
        $this->assertSame('RD-1001', $s1->settlement_ref);
        $this->assertEquals(0, Riders::cashInHand($this->rider->id));
        $coa = app(ChartOfAccounts::class);
        $ledger = app(Ledger::class);
        $this->assertSame(1010.0, $ledger->balance($coa->get('bkash')));
        $this->assertSame(50.0, $ledger->balance($coa->get('courier_fees')));
        $this->assertSame(0.0, $ledger->balance($coa->get('courier_receivable')));
        // আবার একই ডেলিভারি জমা নেয়া যায় না
        $this->expectException(RuntimeException::class);
        app(Riders::class)->deposit($this->rider, [$s1->id], 'cash', null, $this->mgr);
    }
}
