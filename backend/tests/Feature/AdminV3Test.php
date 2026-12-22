<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Reports;
use App\Filament\Pages\StockLevels;
use App\Filament\Pages\Visitors;
use App\Filament\Resources\ExpenseResource\Pages\ManageExpenses;
use App\Filament\Resources\PurchaseResource;
use App\Models\DeliveryZone;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\PurchaseService;
use App\Services\Order\OrderService;
use App\Services\Report\DashboardData;
use App\Services\Report\ReportService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** মালিকের অনুরোধ (2026-12-02): ড্যাশবোর্ড v3, Purchase & Suppliers, Expenses, Admin সোর্স, Visitors */
class AdminV3Test extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
    }

    private function admin(string $role = User::ROLE_SUPER_ADMIN): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN, 'name' => 'Super Admin']);
        $u->assignRole($role);

        return $u;
    }

    private function order(string $source, string $phone = '01811000111', ?Product $p = null): Order
    {
        $p ??= Product::factory()->create(['price' => 1000, 'stock' => 10]);

        return app(OrderService::class)->place([
            'name' => 'রাকিবুল ইসলাম', 'phone' => $phone, 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], $source);
    }

    public function test_dashboard_matches_sample_sections_and_filters_work(): void
    {
        $this->order(Order::SOURCE_WEBSITE);
        $this->order(Order::SOURCE_ADMIN, '01811000112');
        Product::factory()->create(['stock' => 2, 'name' => ['en' => 'Low sheet', 'bn' => 'কম চাদর']]);
        $this->actingAs($this->admin());

        $this->get('/admin')->assertOk()
            ->assertSee(['nr-brand-app', 'Smart POS 365'], false)->assertDontSee('Admin Panel')->assertSee('Visit Website')
            ->assertSee('Purchases')->assertSee('Supplier ledger')->assertSee('Customer ledger')->assertSee('Staff &amp; Roles', false)
            ->assertSee('Search order, customer, product...');

        Livewire::test(Dashboard::class)
            ->assertSee(['Good', "Today's Orders", "Today's Sales", 'To Ship', 'Delivered', 'Total Customers'])
            ->assertSee(['Sales Overview', 'Orders by Source', 'Quick Actions', 'To Do List', 'Recent Orders', 'Low Stock Products'])
            ->assertSee(['Pending Orders (2)', 'Low Stock Products (1)', 'Low sheet', 'রাকিবুল ইসলাম', 'Admin'])
            ->set('range', '7d')->assertSee('Orders')->assertDontSee("Today's Orders")
            ->set('period', 'year')->assertSee('Total Sales (This Year)')
            ->set('range', 'bogus')->assertSet('range', 'today');
    }

    public function test_dashboard_warns_when_no_delivery_zone_is_active(): void
    {
        $this->actingAs($this->admin());
        DeliveryZone::query()->update(['is_active' => false]);
        Livewire::test(Dashboard::class)->assertSee('Online ordering is closed');

        DeliveryZone::query()->first()->update(['is_active' => true, 'charge' => 70]);
        Livewire::test(Dashboard::class)->assertDontSee('Online ordering is closed');
    }

    public function test_bangladeshi_number_format_and_source_donut(): void
    {
        $this->assertSame('4,85,200', DashboardData::bdt(485200));
        $this->assertSame('32,500', DashboardData::bdt(32500));
        $this->assertSame('1,23,45,678', DashboardData::bdt(12345678));

        $this->order(Order::SOURCE_WEBSITE);
        $this->order(Order::SOURCE_ADMIN, '01811000113');
        $src = app(DashboardData::class)->sources('month');
        $this->assertSame(2, $src['total']);
        $this->assertSame(6, count($src['rows'])); // স্যাম্পলের ৬টা সোর্স
        $this->assertSame(1, collect($src['rows'])->firstWhere('key', 'admin')['count']);
        $this->assertCount(2, DashboardData::donut($src['rows'])['segs']);
    }

    public function test_order_staff_sees_orders_but_not_finance_menus(): void
    {
        $this->actingAs($this->admin(User::ROLE_ORDER_STAFF));

        $this->get('/admin')->assertOk()->assertSee('Orders')
            ->assertDontSee('Supplier ledger')->assertDontSee('>Expenses<', false);
        $this->get(PurchaseResource::getUrl())->assertForbidden();
        $this->get(Visitors::getUrl())->assertForbidden();
    }

    public function test_receiving_purchase_adds_stock_and_updates_cost_once(): void
    {
        $p = Product::factory()->create(['stock' => 3, 'cost_price' => 500]);
        $purchase = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => Supplier::create(['name' => 'Tangail Weavers'])->id,
            'purchase_date' => now(), 'status' => Purchase::ORDERED, 'other_cost' => 100]);
        $purchase->items()->create(['product_id' => $p->id, 'description' => 'Sheets', 'qty' => 10, 'unit_cost' => 450, 'line_total' => 4500]);
        app(PurchaseService::class)->recalc($purchase);
        $this->assertEquals(4600, $purchase->fresh()->total);

        app(PurchaseService::class)->receive($purchase);
        $this->assertSame(13.0, $p->fresh()->stock);
        // weighted average (ফেজ ১১): (৩×৫০০ + ১০×৪৬০) ÷ ১৩ = ৪৬৯.২৩ — ৪৬০ = ৪৫০ + অন্য খরচের ভাগ
        $this->assertEquals(469.23, $p->fresh()->cost_price);
        $this->assertSame(Purchase::RECEIVED, $purchase->fresh()->status);
        $this->assertEquals(4600, $purchase->supplier->due());

        $this->expectException(RuntimeException::class);
        app(PurchaseService::class)->receive($purchase->fresh());
    }

    public function test_expenses_reduce_net_profit_in_reports(): void
    {
        $this->actingAs($this->admin());
        $p = Product::factory()->create(['price' => 1000, 'cost_price' => 600, 'stock' => 5]);
        $o = $this->order(Order::SOURCE_WEBSITE, '01811000114', $p);
        $o->forceFill(['status' => Order::DELIVERED])->save();
        $cat = ExpenseCategory::where('name', 'Facebook Ads')->firstOrFail();

        Livewire::test(ManageExpenses::class)
            ->callAction('create', ['expense_date' => now()->toDateString(), 'expense_category_id' => $cat->id, 'amount' => 150, 'method' => 'bkash'])
            ->assertHasNoActionErrors();
        $this->assertSame(auth()->id(), Expense::first()->created_by);

        $profit = (new ReportService(now()->toDateString(), now()->toDateString()))->profit();
        $this->assertEquals(1060, $profit['revenue']);   // ১০০০ + ডেলিভারি ৬০
        $this->assertEquals(600, $profit['cogs']);
        $this->assertEquals(460, $profit['gross_profit']);
        $this->assertEquals(310, $profit['net_profit']);  // − খরচ ১৫০

        Livewire::test(Reports::class)->assertSee('Profit &amp; expenses', false)->assertSee('Facebook Ads');
    }

    public function test_visits_are_recorded_without_bots_and_classified(): void
    {
        $body = ['vid' => 'aaaaaaaa-1111', 'sid' => 'bbbbbbbb-2222', 'path' => '/product/kantha?x=1', 'referrer' => 'https://m.facebook.com/story', 'lang' => 'bn'];
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148'])
            ->postJson('/api/visit', $body)->assertOk();
        $this->withHeaders(['User-Agent' => 'facebookexternalhit/1.1'])->postJson('/api/visit', $body)->assertOk();
        $this->postJson('/api/visit', ['vid' => '<script>', 'sid' => 'x', 'path' => '/'])->assertUnprocessable();

        $this->assertSame(1, PageView::count());
        $v = PageView::first();
        $this->assertSame(['product', 'facebook', 'mobile', '/product/kantha'], [$v->page_type, $v->source, $v->device, $v->path]);
        $this->assertNotSame('aaaaaaaa-1111', $v->visitor_id); // হ্যাশ করা

        $this->actingAs($this->admin());
        Livewire::test(Visitors::class)->assertSee('Facebook')->assertSee('/product/kantha')->call('setDays', 7)->assertSet('days', 7);
    }

    public function test_stock_page_low_filter_and_settings_hub(): void
    {
        $low = Product::factory()->create(['stock' => 1]);
        $ok = Product::factory()->create(['stock' => 50]);
        $this->actingAs($this->admin());

        Livewire::test(StockLevels::class)->call('nrSetCard', 'low')->assertCanSeeTableRecords([$low])->assertCanNotSeeTableRecords([$ok]);
        $this->get('/admin/settings')->assertOk()->assertSee('Payment &amp; messaging', false)->assertSee('Delivery charges');
        $this->get('/admin/roles')->assertOk()->assertSee('Order Staff');
    }
}
