<?php

namespace Tests\Feature;

use App\Filament\Resources\BranchResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\Account;
use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Inventory\StockService;
use App\Services\Order\CheckoutException;
use App\Services\Order\OrderService;
use App\Support\Branches;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** v1.19.0 — Multi-branch মডিউল (plan.md §১৪.ছ) */
class MultiBranchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private DeliveryZone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->owner = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->owner->assignRole(User::ROLE_SUPER_ADMIN);
        $this->zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);
    }

    private function enable(): void
    {
        Modules::save(['branches' => true, 'inventory' => true]);
        Branches::flush();
    }

    /** শাখা + তার গুদাম + স্টাফ (অর্ডার স্টাফ) */
    private function branch(string $name, string $code): array
    {
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $b = BranchResource::saveWith(null, ['name' => $name, 'code' => $code, 'staff' => [$staff->id]]);

        return [$b, Warehouse::withoutGlobalScope('branch')->where('branch_id', $b->id)->firstOrFail(), $staff];
    }

    private function phoneOrder(Product $p, int $qty = 1): Order
    {
        return app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => '0171'.random_int(1000000, 9999999), 'address' => 'Mirpur 10, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => $p->id, 'qty' => $qty]],
        ], Order::SOURCE_PHONE, ['created_by' => auth()->id()]);
    }

    public function test_off_by_default_everything_stays_in_head_office(): void
    {
        $this->assertFalse(Branches::enabled());
        $ho = Branch::where('is_head_office', true)->sole();
        $this->assertSame('HO', $ho->code);
        $this->assertSame($ho->id, Warehouse::query()->value('branch_id') ?? $ho->id);

        $this->actingAs($this->owner);
        $o = $this->phoneOrder(Product::factory()->create());
        $this->assertSame($ho->id, $o->branch_id);
        $this->assertNull($o->warehouse_id);
        $this->assertMatchesRegularExpression('/^[A-Z]+-\d{6}-\d+$/', $o->order_no); // শাখার কোড নেই
        $this->assertSame([], Branches::switcherOptions($this->owner));
    }

    public function test_branch_staff_see_only_their_branch_and_orders_get_branch_code(): void
    {
        $this->enable();
        [$mrp, $whMrp, $staff] = $this->branch('Mirpur', 'mrp');
        $this->assertSame('MRP', $mrp->code);
        $p = Product::factory()->create(); // স্টক Online (ডিফল্ট) গুদামে
        app(StockService::class)->adjust($p->id, null, $whMrp->id, 5);

        $this->actingAs($staff);
        $mine = $this->phoneOrder($p);
        $this->assertSame($mrp->id, $mine->branch_id);
        $this->assertSame($whMrp->id, $mine->warehouse_id);
        $this->assertStringContainsString('-MRP-', $mine->order_no);

        $this->actingAs($this->owner);
        $hoOrder = $this->phoneOrder($p);
        $this->assertSame(Branches::headOfficeId(), $hoOrder->branch_id);
        $this->assertStringNotContainsString('-MRP-', $hoOrder->order_no);

        // স্টাফ শুধু নিজের শাখা; মালিক সব, আর বাছাই করলে শুধু সেই শাখা
        $this->actingAs($staff);
        Livewire::test(ListOrders::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$hoOrder]);
        $this->get('/admin/orders/'.$hoOrder->id)->assertNotFound();

        $this->actingAs($this->owner);
        Livewire::test(ListOrders::class)->assertCanSeeTableRecords([$mine, $hoOrder]);
        $this->post('/admin/branch', ['branch' => $mrp->id])->assertRedirect();
        Branches::flush();
        Livewire::test(ListOrders::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$hoOrder]);

        // অন্য শাখা বাছাই করা যায় না
        $this->actingAs($staff)->post('/admin/branch', ['branch' => Branches::headOfficeId()])->assertForbidden();
    }

    public function test_stock_never_crosses_branches_and_website_sees_only_online_warehouse(): void
    {
        $this->enable();
        [, $whMrp, $staff] = $this->branch('Mirpur', 'MRP');
        $online = Branches::onlineWarehouse();
        $s = app(StockService::class);
        $p = Product::factory()->create(['stock' => 0]);
        $s->adjust($p->id, null, $whMrp->id, 4); // শুধু মিরপুরে আছে

        // ওয়েবসাইট: Online গুদামে নেই → স্টকে নেই, অর্ডার হয় না
        $this->assertSame(0.0, Branches::onlineStock($p->id));
        $this->getJson('/api/products/'.$p->slug)->assertOk()->assertJsonPath('data.stock', 0);
        try {
            app(OrderService::class)->place(['name' => 'A', 'phone' => '01711000001', 'address' => 'Dhaka', 'delivery_zone_id' => $this->zone->id,
                'items' => [['product_id' => $p->id, 'qty' => 1]]], Order::SOURCE_WEBSITE);
            $this->fail('website must not sell branch stock');
        } catch (CheckoutException) {
            $this->assertTrue(true);
        }

        // মিরপুরের অর্ডার মিরপুরের গুদাম থেকেই যায়
        $this->actingAs($staff);
        $o = $this->phoneOrder($p, 3);
        app(\App\Services\Order\OrderStatusService::class)->change($o, Order::CONFIRMED);
        $this->assertSame(1.0, $s->qtyIn($whMrp->id, $p->id));
        $this->assertSame(0.0, $s->qtyIn($online->id, $p->id));

        // অন্য শাখায় কত আছে (শুধু দেখা)
        $this->assertSame([$p->id => 'MRP 1'], Branches::otherStock([$p->id], Branches::headOfficeId()));
    }

    public function test_branch_cash_and_accounts_by_branch(): void
    {
        $this->enable();
        [$mrp, , $staff] = $this->branch('Mirpur', 'MRP');
        $staff->syncRoles([User::ROLE_MANAGER]);
        \Spatie\Permission\Models\Role::findByName(User::ROLE_MANAGER, 'web')->revokePermissionTo('all_branches.view');
        $cat = ExpenseCategory::firstOrCreate(['name' => 'Branch test rent'], ['is_active' => true]);

        $this->actingAs($staff);
        $e = Expense::create(['expense_category_id' => $cat->id, 'expense_date' => now(), 'amount' => 500, 'method' => 'cash']);
        $this->assertSame($mrp->id, $e->branch_id);
        $cash = Account::where('system_key', 'branch_cash:'.$mrp->id)->sole();
        $this->assertSame('Cash – Mirpur', $cash->name);
        $entry = JournalEntry::withoutGlobalScope('branch')->where('source_event', 'expense.recorded')->sole();
        $this->assertSame($mrp->id, $entry->branch_id);

        $ledger = app(Ledger::class);
        $this->assertSame(-500.0, $ledger->balance($cash));
        $this->actingAs($this->owner);
        $mainCash = app(ChartOfAccounts::class)->get('cash');
        $this->post('/admin/branch', ['branch' => Branches::headOfficeId()]);
        Branches::flush();
        $this->assertSame(0.0, $ledger->balance($cash)); // HO বাছাই করলে মিরপুরের খরচ নেই
        $this->assertSame(0.0, $ledger->balance($mainCash));
    }

    public function test_transfer_between_branches_is_send_then_receive(): void
    {
        $this->enable();
        [, $whMrp, $staff] = $this->branch('Mirpur', 'MRP');
        $online = Branches::onlineWarehouse();
        $s = app(StockService::class);
        $p = Product::factory()->create(['stock' => 10]);

        $this->actingAs($this->owner);
        $t = StockTransfer::create(['transfer_no' => StockTransfer::nextNumber(), 'from_warehouse_id' => $online->id, 'to_warehouse_id' => $whMrp->id, 'transfer_date' => now()]);
        $t->items()->create(['product_id' => $p->id, 'qty' => 4]);
        $this->assertTrue($t->betweenBranches());

        try {
            $s->completeTransfer($t);
            $this->fail('cross-branch needs send + receive');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        $s->sendTransfer($t);
        $this->assertSame('in_transit', $t->fresh()->status);
        $this->assertSame(6.0, $s->qtyIn($online->id, $p->id));
        $this->assertSame(0.0, $s->qtyIn($whMrp->id, $p->id));

        $this->actingAs($staff);
        $this->assertTrue(StockTransfer::canActAt($whMrp->id));
        $this->assertFalse(StockTransfer::canActAt($online->id));
        $s->receiveTransfer($t);
        $this->assertSame('completed', $t->fresh()->status);
        $this->assertSame(4.0, $s->qtyIn($whMrp->id, $p->id));
        $this->assertSame(10.0, (float) $p->fresh()->stock); // মোট স্টক একই
    }

    public function test_module_cannot_be_switched_off_with_several_branches(): void
    {
        $this->enable();
        $this->branch('Mirpur', 'MRP');
        $this->assertNotNull(Modules::validate(['branches' => false, 'storefront' => true]));
        $this->assertNull(Modules::validate(['branches' => true, 'storefront' => true]));
        $this->assertTrue(Modules::isBuilt('offline_sync')); // v1.20.0-এ তৈরি, ডিফল্টে বন্ধ
        $this->assertFalse(Modules::isBuilt('social_inbox')); // আসন্ন মডিউল (Meta-র অনুমোদন লাগে)
        $this->assertFalse(Modules::enabled('offline_sync'));
    }
}
