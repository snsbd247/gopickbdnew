<?php

namespace Tests\Feature;

use App\Filament\Resources\DealerResource;
use App\Filament\Resources\DealerResource\Pages\ListDealers;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Order\PriceCalculator;
use App\Services\Settings\SettingsRepository;
use App\Services\Wholesale\Wholesale;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Wholesale & dealer (মডিউল wholesale, মালিক 2026-12-20 "next") */
class WholesaleTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Inside Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
    }

    private function payload(Product $p, int $qty, string $phone = '01711111111'): array
    {
        return ['name' => 'Karim Store', 'phone' => $phone, 'address' => 'Shop 4, Mirpur 10', 'delivery_zone_id' => $this->zone->id,
            'payment_method' => 'cod', 'items' => [['product_id' => $p->id, 'qty' => $qty]]];
    }

    public function test_dealer_prices_follow_the_rules(): void
    {
        $p = Product::factory()->create(['price' => 100, 'sale_price' => null, 'wholesale_price' => 80, 'wholesale_min_qty' => 5, 'stock' => 50]);
        $plain = Product::factory()->create(['price' => 200, 'sale_price' => null, 'stock' => 50]);
        $calc = app(PriceCalculator::class);

        // মডিউল বন্ধ বা ডিলার নয়: খুচরা
        $this->assertNull(Wholesale::dealerByPhone('01711111111'));
        $this->assertEquals(1000, $calc->quote([['product_id' => $p->id, 'qty' => 10]], null)['subtotal']);

        Modules::save(['wholesale' => true]);
        $q = $calc->quote([['product_id' => $p->id, 'qty' => 10], ['product_id' => $plain->id, 'qty' => 1]], null, wholesale: true);
        $this->assertEquals(800 + 200, $q['subtotal']); // দাম না দেয়া পণ্য: ডিফল্ট % নেই → খুচরা
        $this->assertTrue($q['lines'][0]['wholesale']);
        $this->assertEquals(100, $q['lines'][0]['retail_price']);
        $this->assertFalse($q['lines'][1]['wholesale']);
        // সর্বনিম্ন পরিমাণের কম: খুচরা
        $this->assertEquals(400, $calc->quote([['product_id' => $p->id, 'qty' => 4]], null, wholesale: true)['subtotal']);
        // ডিফল্ট ছাড় ১০%
        app(SettingsRepository::class)->set(Wholesale::DISCOUNT, '10');
        $this->assertEquals(180, $calc->quote([['product_id' => $plain->id, 'qty' => 1]], null, wholesale: true)['subtotal']);
        // ডিলারের দাম খুচরার বেশি হলে খাটে না
        $p->update(['wholesale_price' => 150]);
        $this->assertEquals(1000, $calc->quote([['product_id' => $p->id, 'qty' => 10]], null, wholesale: true)['subtotal']);
    }

    public function test_customer_applies_admin_approves_and_website_uses_dealer_price_only_when_logged_in(): void
    {
        Modules::save(['wholesale' => true]);
        app(SettingsRepository::class)->set(Wholesale::MIN_ORDER, '500');
        $p = Product::factory()->create(['price' => 100, 'sale_price' => null, 'wholesale_price' => 70, 'stock' => 100]);
        $u = User::factory()->create(['phone' => '01711111111', 'phone_verified_at' => now()]);
        $this->actingAs($u, 'sanctum')->getJson('/api/me/dealer')->assertOk()->assertJsonPath('data.can_apply', false);
        $c = Customer::create(['name' => 'Karim', 'phone' => '01711111111', 'user_id' => $u->id]);

        $this->actingAs($u, 'sanctum')->postJson('/api/me/dealer', ['business_name' => 'Karim Store', 'note' => 'Mirpur'])->assertOk()
            ->assertJsonPath('data.status', 'pending');
        $this->assertSame(1, $this->mgr->fresh()->unreadNotifications()->count());
        $this->actingAs($u, 'sanctum')->postJson('/api/me/dealer', ['business_name' => 'Again'])->assertUnprocessable();

        // অনুমোদনের আগে খুচরা
        $this->actingAs($u, 'sanctum')->getJson('/api/products/'.$p->slug)->assertJsonPath('data.dealer', null);
        Livewire::actingAs($this->mgr, 'web')->test(ListDealers::class)->assertCanSeeTableRecords([$c])
            ->callTableAction('approve', $c, ['credit_limit' => 2000]);
        $c->refresh();
        $this->assertSame(Wholesale::APPROVED, $c->dealer_status);
        $this->assertEquals(2000, $c->credit_limit);

        // লগইন করা ডিলার: পাতায় ডিলার দাম, কোট আর অর্ডারে ডিলার দাম, ডিলারের সর্বনিম্ন অর্ডার
        $this->actingAs($u, 'sanctum')->getJson('/api/products/'.$p->slug)->assertJsonPath('data.dealer.price', 70);
        $this->actingAs($u, 'sanctum')->postJson('/api/cart/quote', ['items' => [['product_id' => $p->id, 'qty' => 5]], 'delivery_zone_id' => $this->zone->id])
            ->assertOk()->assertJsonPath('subtotal', 350)->assertJsonPath('lines.0.wholesale', true);
        $this->actingAs($u, 'sanctum')->postJson('/api/checkout', $this->payload($p, 5))->assertUnprocessable(); // ৳৩৫০ < ৳৫০০
        $no = $this->actingAs($u, 'sanctum')->postJson('/api/checkout', $this->payload($p, 10))->assertCreated()->json('order_no');
        $o = Order::where('order_no', $no)->sole();
        $this->assertEquals(700, $o->subtotal);
        $this->assertTrue($o->is_wholesale);
        $this->actingAs($u, 'sanctum')->getJson('/api/me/dealer')->assertJsonPath('data.status', 'approved');

        // অতিথি ডিলারের নম্বর লিখলে খুচরা দাম (অন্যের নম্বর দিয়ে দাম নেয়া যায় না)
        $this->app['auth']->forgetGuards();
        $no2 = $this->postJson('/api/checkout', $this->payload($p, 10))->assertCreated()->json('order_no');
        $this->assertEquals(1000, Order::where('order_no', $no2)->value('subtotal'));
        $this->assertFalse((bool) Order::where('order_no', $no2)->value('is_wholesale'));

        // স্টাফের ফোন অর্ডার: ফোন নম্বর দিয়ে ডিলার দাম
        $staffOrder = app(OrderService::class)->place($this->payload($p, 3), Order::SOURCE_PHONE, ['created_by' => $this->mgr->id]);
        $this->assertEquals(210, $staffOrder->subtotal);
        // ল্যান্ডিং পেজে কখনো নয়
        $this->assertFalse(Wholesale::forOrder(Order::SOURCE_LANDING, '01711111111', $u->id));

        // অ্যাডমিন: তালিকায় চিহ্ন, ডিলার সরালে আবার খুচরা
        $this->actingAs($this->mgr, 'web')->get(\App\Filament\Resources\OrderResource::getUrl())->assertOk()->assertSee('nr-dealer', false);
        Livewire::actingAs($this->mgr, 'web')->test(ListDealers::class)->callTableAction('reject', $c, ['reason' => 'Closed shop']);
        $this->assertNull(Wholesale::dealerByPhone('01711111111'));
    }

    public function test_admin_adds_dealer_pos_uses_price_and_credit_limit(): void
    {
        $this->actingAs($this->mgr, 'web')->get(DealerResource::getUrl())->assertForbidden();
        Modules::save(['wholesale' => true, 'pos' => true]);
        $this->actingAs($this->mgr, 'web')->get(DealerResource::getUrl())->assertOk()->assertSee(['Dealers', 'Add dealer']);
        Livewire::actingAs($this->mgr, 'web')->test(ListDealers::class)
            ->callAction('addDealer', ['phone' => '01911000555', 'name' => 'Rahim', 'business_name' => 'Rahim Traders', 'credit_limit' => 300])
            ->assertHasNoActionErrors();
        $c = Customer::where('phone', '01911000555')->sole();
        $this->assertTrue(Wholesale::isDealer($c));

        // POS: ফোন দিলে ডিলার দাম; বাকির সীমা
        $p = Product::factory()->create(['price' => 100, 'sale_price' => null, 'wholesale_price' => 90, 'stock' => 100]);
        $pos = app(\App\Services\Pos\PosService::class);
        $terminal = \App\Models\PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => app(\App\Services\Inventory\StockService::class)->defaultWarehouse()->id]);
        $s = $pos->openSession($terminal, $this->mgr, 0);
        $q = $pos->quote($s, [['product_id' => $p->id, 'qty' => 2]], phone: '01911000555', by: $this->mgr);
        $this->assertEquals(180, $q['subtotal']);
        $o = $pos->checkout($s, ['items' => [['product_id' => $p->id, 'qty' => 3]], 'phone' => '01911000555', 'payments' => [['method' => 'cash', 'amount' => 70]]], $this->mgr);
        $this->assertTrue($o->is_wholesale);
        $this->assertEquals(270, $o->total);
        try {
            $pos->checkout($s, ['items' => [['product_id' => $p->id, 'qty' => 2]], 'phone' => '01911000555', 'payments' => []], $this->mgr);
            $this->fail('Credit limit not enforced');
        } catch (\App\Services\Order\CheckoutException $e) {
            $this->assertStringContainsString('Credit limit', $e->getMessage());
        }
    }
}
