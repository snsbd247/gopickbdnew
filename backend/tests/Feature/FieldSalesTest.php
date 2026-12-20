<?php

namespace Tests\Feature;

use App\Filament\Pages\Field\MyRoute;
use App\Filament\Pages\FieldSalesReport;
use App\Filament\Resources\SrRouteResource;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\SrRoute;
use App\Models\SrVisit;
use App\Models\User;
use App\Services\FieldSales\FieldSales;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Field sales / SR (মডিউল field_sales, v1.32.0 — মালিক 2026-12-20 "PWA আর Field sales একসাথে") */
class FieldSalesTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private User $sr;

    private DeliveryZone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->sr = User::factory()->create(['type' => User::TYPE_ADMIN, 'name' => 'Sohel SR', 'phone' => '01911000999']);
        $this->sr->assignRole(User::ROLE_SR);
    }

    public function test_sr_takes_orders_on_route_and_report_shows_target(): void
    {
        $this->actingAs($this->mgr, 'web')->get(SrRouteResource::getUrl())->assertForbidden();
        Modules::save(['field_sales' => true]);
        app(SettingsRepository::class)->set(FieldSales::FREE_DELIVERY, '1');

        $shop = Customer::create(['name' => 'Karim', 'phone' => '01722333444', 'business_name' => 'Karim Store', 'address' => 'Shop 5, Kazipara, Mirpur']);
        $route = SrRoute::create(['name' => 'Mirpur', 'sr_id' => $this->sr->id, 'days' => []]);
        $route->customers()->attach($shop->id, ['sort' => 1]);
        $other = SrRoute::create(['name' => 'Not mine', 'sr_id' => $this->mgr->id]);
        $p = Product::factory()->create(['price' => 200, 'sale_price' => null, 'stock' => 50]);

        // SR-এর হোম = My route; অ্যাডমিনের রুট পাতা SR খুলতে পারে না
        $this->actingAs($this->sr, 'web')->get(MyRoute::getUrl())->assertOk()->assertSee('Karim Store')->assertDontSee('Not mine');
        $this->actingAs($this->sr, 'web')->get(SrRouteResource::getUrl())->assertForbidden();
        $this->actingAs($this->sr, 'web')->get(FieldSalesReport::getUrl())->assertForbidden();

        \Filament\Forms\Components\Repeater::fake(); // টেস্টে সারির key সংখ্যা (UUID নয়)
        Livewire::actingAs($this->sr, 'web')->test(MyRoute::class)
            ->callAction('order', ['items' => [['item' => (string) $p->id, 'qty' => 5]], 'note' => 'Deliver Sunday'], ['id' => $shop->id])
            ->assertHasNoActionErrors();
        $o = Order::where('source', Order::SOURCE_FIELD)->firstOrFail();
        $this->assertSame($this->sr->id, $o->created_by);
        $this->assertEquals(1000, $o->subtotal);   // দাম সার্ভারে
        $this->assertEquals(0, $o->delivery_charge); // সেটিং: ডেলিভারি ফ্রি
        $this->assertSame('Shop 5, Kazipara, Mirpur', $o->address);
        $this->assertSame('Karim Store', $o->name);
        $this->assertEquals(45, $p->fresh()->stock);
        $this->assertSame('ordered', SrVisit::first()->result);
        $this->assertSame($o->id, SrVisit::first()->order_id);

        // অন্যের রুটের দোকানে অর্ডার নয়
        $stranger = Customer::create(['name' => 'X', 'phone' => '01722333555', 'address' => 'Somewhere']);
        $other->customers()->attach($stranger->id);
        Livewire::actingAs($this->sr, 'web')->test(MyRoute::class, ['route' => $other->id])
            ->callAction('order', ['items' => [['item' => (string) $p->id, 'qty' => 1]]], ['id' => $stranger->id]);
        $this->assertSame(1, Order::where('source', Order::SOURCE_FIELD)->count());

        // অর্ডার নেই + নতুন দোকান
        $shop2 = app(FieldSales::class)->addOutlet($this->sr, 'Rahim Traders', 'Rahim', '01733444555', 'Shop 9, Mirpur 10', $route->id);
        $this->assertSame(2, $route->customers()->count());
        Livewire::actingAs($this->sr, 'web')->test(MyRoute::class)
            ->callAction('noOrder', ['result' => 'no_order', 'reason' => 'Enough stock', 'more' => 'Next week'], ['id' => $shop2->id])
            ->assertHasNoActionErrors();
        $this->assertSame('Enough stock — Next week', SrVisit::where('customer_id', $shop2->id)->value('reason'));

        // টার্গেট আর রিপোর্ট
        app(FieldSales::class)->setTarget($this->sr, now()->format('Y-m'), 4000);
        $pg = app(FieldSales::class)->progress($this->sr->id);
        $this->assertSame(25, $pg['pct']);
        $this->assertSame(2, $pg['visits']);
        $this->assertSame(50, $pg['strike']);
        $this->actingAs($this->mgr, 'web')->get(FieldSalesReport::getUrl())->assertOk()->assertSee('Sohel SR')->assertSee('25%');
        Livewire::actingAs($this->mgr, 'web')->test(FieldSalesReport::class)
            ->callAction('target', ['sr_id' => $this->sr->id, 'month' => now()->format('Y-m'), 'amount' => 5000])->assertHasNoActionErrors();
        $this->assertSame(20, app(FieldSales::class)->progress($this->sr->id)['pct']);
        $this->actingAs($this->mgr, 'web')->get(SrRouteResource::getUrl())->assertOk()->assertSee('Mirpur');
    }
}
