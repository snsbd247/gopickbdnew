<?php

namespace Tests\Feature;

use App\Filament\Pages\MarketplaceSettings;
use App\Filament\Pages\ProductApprovals;
use App\Filament\Resources\VendorEarningResource;
use App\Filament\Resources\VendorPayoutResource;
use App\Filament\Resources\VendorResource;
use App\Filament\Vendor\Pages\Register;
use App\Filament\Vendor\Resources\ProductResource as VendorProductResource;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEarning;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Inventory\StockService;
use App\Services\Marketplace\CommissionService;
use App\Services\Marketplace\VendorService;
use App\Services\Order\OrderStatusService;
use App\Services\Returns\ReturnService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** ফেজ ১৫ — Multi-vendor + Commission */
class MultivendorTest extends TestCase
{
    use RefreshDatabase;

    private VendorService $mv;
    private SettingsRepository $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->s = app(SettingsRepository::class);
        Modules::save(['multivendor' => true]);
        $this->s->set(CommissionService::DEFAULT_TYPE, 'percent');
        $this->s->set(CommissionService::DEFAULT_VALUE, '10');
        $this->mv = app(VendorService::class);
        DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
    }

    private function vendor(string $name = 'Rupa Crafts', array $over = []): Vendor
    {
        $v = $this->mv->register(['shop_name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'@example.com', 'password' => 'secret123',
            'phone' => '018'.str_pad((string) crc32($name) % 100000000, 8, '0', STR_PAD_LEFT), 'payout_method' => 'bkash', 'payout_account' => '01800000000'], true);
        $v->update($over);

        return $v->fresh();
    }

    private function bal(string $k): float
    {
        return app(Ledger::class)->balance(app(ChartOfAccounts::class)->get($k));
    }

    private function admin(): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);

        return $u;
    }

    private function deliveredOrder(Product $p, int $qty): Order
    {
        $user = User::factory()->create(['phone' => '01711111111']);
        Customer::create(['name' => 'Rina', 'phone' => '01711111111', 'user_id' => $user->id]);
        $no = $this->actingAs($user)->postJson('/api/checkout', [
            'name' => 'Rina', 'phone' => '01711111111', 'address' => 'House 1, Road 2, Dhanmondi', 'delivery_zone_id' => DeliveryZone::first()->id,
            'payment_method' => 'cod', 'items' => [['product_id' => $p->id, 'qty' => $qty]],
        ])->assertCreated()->json('order_no');
        $o = Order::where('order_no', $no)->firstOrFail();
        foreach ([Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED] as $to) {
            $o = app(OrderStatusService::class)->change($o, $to);
        }

        return $o;
    }

    public function test_storefront_shows_only_approved_vendor_products_when_module_on(): void
    {
        $v = $this->vendor();
        $live = Product::factory()->create(['vendor_id' => $v->id, 'approval_status' => 'approved']);
        $waiting = Product::factory()->create(['vendor_id' => $v->id, 'approval_status' => 'pending']);
        $own = Product::factory()->create();

        $ids = collect($this->getJson('/api/products?per_page=48')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($live->id) && $ids->contains($own->id));
        $this->assertFalse($ids->contains($waiting->id));
        $this->getJson('/api/products/'.$live->slug)->assertOk()->assertJsonPath('data.sold_by.name', 'Rupa Crafts');
        $this->getJson('/api/products/'.$own->slug)->assertOk()->assertJsonPath('data.sold_by', null);
        $this->getJson('/api/products?vendor='.$v->slug)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('vendor.name', 'Rupa Crafts');

        // ভেন্ডর সাসপেন্ড → লুকানো; মডিউল বন্ধ → সব ভেন্ডর-প্রোডাক্ট লুকানো আর প্যানেল বন্ধ
        $this->mv->setStatus($v, 'suspended', 'Late deliveries');
        $this->getJson('/api/products/'.$live->slug)->assertNotFound();
        $this->mv->setStatus($v, 'approved');
        Modules::save(['multivendor' => false]);
        $this->getJson('/api/products/'.$live->slug)->assertNotFound();
        $this->actingAs($v->user)->get('/vendor')->assertForbidden();
    }

    public function test_commission_priority_product_category_vendor_default(): void
    {
        $c = app(CommissionService::class);
        $parent = Category::factory()->create(['commission_type' => 'percent', 'commission_value' => 15]);
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $plain = Category::factory()->create();
        $v = $this->vendor('Fixed Shop', ['commission_type' => 'fixed', 'commission_value' => 50]);
        $v2 = $this->vendor('Plain Shop');

        $this->assertSame(['percent', 20.0, 'product'], $c->rateFor(new Product(['category_id' => $child->id, 'commission_type' => 'percent', 'commission_value' => 20]), $v));
        $this->assertSame(['percent', 15.0, 'category'], $c->rateFor(new Product(['category_id' => $child->id]), $v)); // মূল ক্যাটাগরির হার
        $this->assertSame(['fixed', 50.0, 'vendor'], $c->rateFor(new Product(['category_id' => $plain->id]), $v));
        $this->assertSame(['percent', 10.0, 'default'], $c->rateFor(new Product(['category_id' => $plain->id]), $v2));
        $this->assertSame(150.0, CommissionService::compute(1000, 3, 'fixed', 50));
        $this->assertSame(100.0, CommissionService::compute(100, 3, 'fixed', 50)); // বিক্রির বেশি নয়
    }

    public function test_delivery_earning_hold_settle_return_payout_and_accounting(): void
    {
        $this->s->set(VendorService::SETTLE_DAYS, '7');
        $this->s->set(VendorService::MIN_PAYOUT, '100');
        $v = $this->vendor();
        $p = Product::factory()->create(['vendor_id' => $v->id, 'price' => 1000, 'cost_price' => 600, 'stock' => 10, 'commission_type' => 'percent', 'commission_value' => 20]);

        $o = $this->deliveredOrder($p, 2);
        $this->assertSame($v->id, $o->items->first()->vendor_id);
        $e = VendorEarning::where('order_id', $o->id)->firstOrFail();
        $this->assertSame([2000.0, 400.0, 1600.0, 'pending'], [(float) $e->sale_amount, (float) $e->commission, (float) $e->earning, $e->status]);
        $this->assertSame(1600.0, $this->bal('vendor_payable'));
        $this->assertSame(0.0, $this->bal('cogs')); // ভেন্ডরের মাল দোকানের কেনা নয়
        $this->assertSame(1600.0, $this->bal('vendor_cost'));

        $this->assertSame(0, $this->mv->settle()); // এখনো হোল্ডে
        $this->travel(8)->days();
        $this->assertSame(1, $this->mv->settle());
        $this->assertSame(1600.0, $this->mv->available($v));

        // ডেলিভারির পর ১ পিস ফেরত → উল্টো লাইন (−৮০০), পরের সেটেলমেন্টে কাটা
        $rs = app(ReturnService::class);
        $r = $rs->create($o, [['order_item_id' => $o->items->first()->id, 'qty' => 1]], 'quality');
        $rs->receive($r, app(StockService::class)->defaultWarehouse()->id, []);
        $rev = VendorEarning::where('type', 'reversal')->firstOrFail();
        $this->assertSame([-1.0, -1000.0, -200.0, -800.0], [$rev->qty, (float) $rev->sale_amount, (float) $rev->commission, (float) $rev->earning]);
        $this->artisan('marketplace:settle', ['--all' => true])->assertSuccessful();
        $this->assertSame(800.0, $this->mv->available($v));
        $this->assertSame(800.0, $this->bal('vendor_payable'));

        // টাকা তোলা: সর্বনিম্ন/ব্যালেন্সের বেশি নয়, একটার বেশি অপেক্ষায় নয়, Paid → হিসাব; Reject → ফেরত
        foreach ([50, 900] as $bad) {
            try {
                $this->mv->requestPayout($v, $bad);
                $this->fail("payout {$bad}");
            } catch (\RuntimeException) {
            }
        }
        $po = $this->mv->requestPayout($v, 500);
        $this->assertSame(300.0, $this->mv->available($v));
        $this->mv->payPayout($po, app(ChartOfAccounts::class)->get('bkash')->id, 'TRX123');
        $this->assertSame(300.0, $this->bal('vendor_payable'));
        $po2 = $this->mv->requestPayout($v, 300);
        $this->mv->rejectPayout($po2, 'Wrong number');
        $this->assertSame(300.0, $this->mv->available($v));
        $this->assertSame(300.0, $this->bal('vendor_payable'));
        $this->assertSame(['paid', 'rejected'], [$po->fresh()->status, $po2->fresh()->status]);
    }

    public function test_full_return_after_settlement_can_take_wallet_below_zero(): void
    {
        $this->s->set(VendorService::SETTLE_DAYS, '0'); // সাথে সাথে ওয়ালেটে
        $v = $this->vendor();
        $p = Product::factory()->create(['vendor_id' => $v->id, 'price' => 500, 'stock' => 5]); // ডিফল্ট ১০%
        $o = $this->deliveredOrder($p, 1);
        $this->assertSame(450.0, $this->mv->available($v));
        $po = $this->mv->requestPayout($v, 450);
        app(OrderStatusService::class)->change($o, Order::RETURNED);
        $this->mv->settle($v, true);
        $this->assertSame(-450.0, $this->mv->available($v)); // পরের বিক্রি থেকে কাটা যাবে
        $this->assertSame('requested', $po->fresh()->status);
    }

    public function test_registration_vendor_panel_and_admin_pages(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('vendor'));
        $this->get('/vendor/register')->assertOk();
        Livewire::test(Register::class)
            ->set('data.shop_name', 'Kantha House')->set('data.name', 'Mita')->set('data.phone', '01900000000')
            ->set('data.email', 'mita@example.com')->set('data.password', 'secret123')->set('data.passwordConfirmation', 'secret123')
            ->set('data.payout_method', 'bkash')->set('data.payout_account', '01900000000')
            ->call('register')->assertHasNoErrors();
        $v = Vendor::where('shop_name', 'Kantha House')->firstOrFail();
        $this->assertSame(['pending', User::TYPE_VENDOR], [$v->status, $v->user->type]);

        // অনুমোদনের আগে: ড্যাশবোর্ড দেখা যায়, প্রোডাক্ট যোগ নয়; অ্যাডমিন প্যানেল কখনো নয়
        $this->actingAs($v->user);
        $this->get('/vendor')->assertOk()->assertSee('waiting for approval');
        $this->get(VendorProductResource::getUrl('create', panel: 'vendor'))->assertForbidden();
        $this->get('/admin')->assertForbidden();

        $this->mv->setStatus($v, 'approved');
        $this->actingAs($v->user->fresh());
        foreach (['/vendor', '/vendor/products', '/vendor/products/create', '/vendor/orders', '/vendor/earnings', '/vendor/wallet', '/vendor/profile'] as $url) {
            $this->get($url)->assertOk();
        }
        $cat = Category::factory()->create();
        Livewire::test(\App\Filament\Vendor\Resources\ProductResource\Pages\CreateProduct::class)
            ->set('data.name.en', 'Hand-stitched Kantha')->set('data.category_id', $cat->id)->set('data.price', 2500)->set('data.stock', 4)
            ->call('create')->assertHasNoErrors();
        $p = Product::where('vendor_id', $v->id)->firstOrFail();
        $this->assertSame(['pending', null], [$p->approval_status, $p->cost_price]);
        $this->getJson('/api/products/'.$p->slug)->assertNotFound();

        // অন্য ভেন্ডরের প্রোডাক্ট দেখা যায় না
        $other = Product::factory()->create(['vendor_id' => $this->vendor('Other Shop')->id]);
        $this->get(VendorProductResource::getUrl('edit', ['record' => $other], panel: 'vendor'))->assertNotFound();
        $this->get(route('marketplace.statement', ['vendor' => $v->id]))->assertOk()->assertSee('VENDOR STATEMENT');
        $this->get(route('marketplace.statement', ['vendor' => $other->vendor_id]))->assertForbidden();

        $this->mv->approveProduct($p);
        $this->getJson('/api/products/'.$p->slug)->assertOk();

        // রেজিস্ট্রেশন বন্ধ
        $this->s->set(VendorService::REGISTRATION, '0');
        auth()->logout();
        $this->get('/vendor/register')->assertNotFound();
    }

    public function test_admin_marketplace_pages_and_menu_hidden_when_off(): void
    {
        $v = $this->vendor();
        Product::factory()->create(['vendor_id' => $v->id, 'approval_status' => 'pending']);
        $this->actingAs($this->admin());
        foreach ([VendorResource::getUrl(), VendorResource::getUrl('create'), VendorResource::getUrl('edit', ['record' => $v]), ProductApprovals::getUrl(),
            VendorEarningResource::getUrl(), VendorPayoutResource::getUrl(), MarketplaceSettings::getUrl(), route('marketplace.statement', ['vendor' => $v->id])] as $url) {
            $this->assertSame(200, $this->get($url)->status(), $url);
        }
        Modules::save(['multivendor' => false]);
        $this->get(VendorResource::getUrl())->assertForbidden();
        $this->get(MarketplaceSettings::getUrl())->assertForbidden();
    }
}
