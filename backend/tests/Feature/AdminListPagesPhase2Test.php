<?php

namespace Tests\Feature;

use App\Filament\Pages\StockLevels;
use App\Filament\Resources\BrandResource\Pages\ListBrands;
use App\Filament\Resources\ExpenseResource\Pages\ManageExpenses;
use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\PaymentResource\Pages\ListPayments;
use App\Filament\Resources\PurchaseResource\Pages\ListPurchases;
use App\Filament\Resources\SupplierResource\Pages\ManageSuppliers;
use App\Models\Brand;
use App\Models\DeliveryZone;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Order\OrderService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** ধাপ ২ (UI.md §৩.চ) + মালিকের রিপোর্ট: সব অর্ডারে Edit, A4 প্রিন্ট */
class AdminListPagesPhase2Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($this->admin);
    }

    private function order(): Order
    {
        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);

        return app(OrderService::class)->place([
            'name' => 'Rina', 'phone' => '01911000001', 'address' => 'House 4, Road 8, Banani, Dhaka', 'delivery_zone_id' => $zone->id,
            'items' => [['product_id' => Product::factory()->create(['price' => 1000])->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE);
    }

    private function purchase(Supplier $s, string $status, float $total, float $paid): Purchase
    {
        static $n = 0;

        return Purchase::create(['purchase_no' => 'PO-T-'.++$n, 'supplier_id' => $s->id, 'purchase_date' => now(), 'status' => $status, 'subtotal' => $total, 'total' => $total, 'paid' => $paid]);
    }

    public function test_purchases_and_suppliers(): void
    {
        $s = Supplier::create(['name' => 'Tangail Weavers', 'phone' => '01700000001']);
        $other = Supplier::create(['name' => 'Jessore Kantha']);
        $due = $this->purchase($s, Purchase::RECEIVED, 5000, 2000);
        $draft = $this->purchase($other, Purchase::DRAFT, 1000, 0);

        Livewire::test(ListPurchases::class)
            ->assertSee(['Purchase &amp; Suppliers', 'New Purchase', 'Total Due', '৳ 3,000', 'Tangail Weavers'], false)
            ->call('nrSetCard', 'due')->assertCanSeeTableRecords([$due])->assertCanNotSeeTableRecords([$draft]);
        Livewire::test(ListPurchases::class)->set('f.supplier', (string) $other->id)->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$due]);
        Livewire::test(ListPurchases::class)->set('search', 'Tangail')->call('nrSearch')->assertCanSeeTableRecords([$due])->assertCanNotSeeTableRecords([$draft]);

        Livewire::test(ListPurchases::class)->callTableAction('pay', $due, ['amount' => 1000]);
        $this->assertEquals(3000, $due->fresh()->paid);
        Livewire::test(ListPurchases::class)->mountTableAction('view', $due)->assertSee('Tangail Weavers');
        $this->get(route('admin.print', ['type' => 'purchase', 'id' => $due->id, 'autoprint' => 0]))->assertOk()->assertSee('PURCHASE ORDER')->assertSee('Tangail Weavers');
        Livewire::test(ListPurchases::class)->assertTableActionHidden('delete', $due)->callTableAction('delete', $draft);
        $this->assertModelMissing($draft);

        Livewire::test(ManageSuppliers::class)
            ->assertSee(['Suppliers', 'Add Supplier', 'With Due', '৳ 2,000'])
            ->call('nrSetCard', 'due')->assertCanSeeTableRecords([$s])->assertCanNotSeeTableRecords([$other])
            ->assertTableActionDisabled('delete', $s);
        Livewire::test(ManageSuppliers::class)->callAction('create', ['name' => 'Mirpur Fabrics', 'phone' => '01800000000'])->assertHasNoActionErrors();
        $this->assertDatabaseHas('suppliers', ['name' => 'Mirpur Fabrics']);
    }

    public function test_expenses_cards_create_print_delete(): void
    {
        $ads = ExpenseCategory::where('name', 'Facebook Ads')->firstOrFail();
        $rent = ExpenseCategory::where('name', 'Rent')->firstOrFail();
        $e1 = Expense::create(['expense_category_id' => $ads->id, 'expense_date' => now(), 'amount' => 1500, 'method' => 'bkash', 'note' => 'Boost post']);
        $old = Expense::create(['expense_category_id' => $rent->id, 'expense_date' => now()->subMonthsNoOverflow(2), 'amount' => 9000, 'method' => 'cash']);

        Livewire::test(ManageExpenses::class)
            ->assertSee(['Expenses', 'Add Expense', 'This Month', '৳ 1,500', 'Top Category', 'Facebook Ads'])
            ->call('nrSetCard', 'month')->assertCanSeeTableRecords([$e1])->assertCanNotSeeTableRecords([$old]);
        Livewire::test(ManageExpenses::class)->set('f.category', (string) $rent->id)->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$e1]);
        Livewire::test(ManageExpenses::class)
            ->callAction('create', ['expense_date' => now()->toDateString(), 'expense_category_id' => $ads->id, 'amount' => 200, 'method' => 'cash'])->assertHasNoActionErrors();
        $this->assertSame($this->admin->id, Expense::where('amount', 200)->value('created_by'));
        $this->get(route('admin.print', ['type' => 'expense', 'id' => $e1->id, 'autoprint' => 0]))->assertOk()->assertSee('EXPENSE VOUCHER')->assertSee('Boost post');
        Livewire::test(ManageExpenses::class)->callTableAction('delete', $old);
        $this->assertModelMissing($old);
    }

    public function test_payments_and_brands_and_stock(): void
    {
        $o = $this->order();
        $ok = Payment::create(['order_id' => $o->id, 'amount' => 1060, 'trx_id' => 'TRX123', 'status' => 'completed']);
        $bad = Payment::create(['order_id' => $o->id, 'amount' => 1060, 'status' => 'failed']);
        Livewire::test(ListPayments::class)
            ->assertSee(['bKash Payments', 'Collected', '৳ 1,060', 'TRX123'])
            ->call('nrSetCard', 'failed')->assertCanSeeTableRecords([$bad])->assertCanNotSeeTableRecords([$ok])
            ->assertTableActionHidden('print', $bad);
        Livewire::test(ListPayments::class)->set('search', 'TRX123')->call('nrSearch')->assertCanSeeTableRecords([$ok])->assertCanNotSeeTableRecords([$bad]);
        $this->get(route('admin.print', ['type' => 'payment', 'id' => $ok->id, 'autoprint' => 0]))->assertOk()->assertSee('PAYMENT RECEIPT')->assertSee('TRX123');

        $used = Brand::create(['name' => 'Aarong-like', 'slug' => 'brand-a']);
        $empty = Brand::create(['name' => 'Empty Co', 'slug' => 'brand-b']);
        Product::factory()->create(['brand_id' => $used->id]);
        Livewire::test(ListBrands::class)->assertSee(['Brands', 'With Products'])
            ->call('nrSetCard', 'unused')->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$used])
            ->assertTableActionDisabled('delete', $used)->callTableAction('delete', $empty);
        $this->assertModelMissing($empty);

        $low = Product::factory()->create(['stock' => 3]);
        $p = Product::factory()->create(['stock' => 40]);
        Livewire::test(StockLevels::class)->assertSee(['Stock Levels', 'Stock Value (cost)'])
            ->call('nrSetCard', 'low')->assertCanSeeTableRecords([$low])->assertCanNotSeeTableRecords([$p]);
        Livewire::test(StockLevels::class)->callTableAction('adjust', $low, ['change' => 7]);
        $this->assertSame(10, $low->fresh()->stock);
        Livewire::test(StockLevels::class)->callTableAction('adjust', $low, ['change' => -50]);
        $this->assertSame(10, $low->fresh()->stock); // স্টকের বেশি বাদ দেয়া যায় না — আটকায় (ফেজ ১১)
    }

    public function test_print_routes_are_for_managers_only(): void
    {
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $e = Expense::create(['expense_category_id' => ExpenseCategory::first()->id, 'expense_date' => now(), 'amount' => 10, 'method' => 'cash']);
        $this->actingAs($staff)->get(route('admin.print', ['type' => 'expense', 'id' => $e->id]))->assertForbidden();
    }

    public function test_every_order_can_be_edited_but_money_is_locked_after_shipping(): void
    {
        $o = $this->order();
        $o->forceFill(['status' => Order::DELIVERED])->save();
        $total = (float) $o->total;

        $this->get(\App\Filament\Resources\OrderResource::getUrl('edit', ['record' => $o]))->assertOk();
        Livewire::test(EditOrder::class, ['record' => $o->getRouteKey()])
            ->assertFormFieldIsDisabled('delivery_charge')->assertFormFieldIsDisabled('discount')
            ->fillForm(['name' => 'Rina Akter', 'area' => 'Banani'])->call('save')->assertHasNoFormErrors();
        $o->refresh();
        $this->assertSame(['Rina Akter', 'Banani', $total], [$o->name, $o->area, (float) $o->total]);
    }

    public function test_invoice_and_packing_slip_are_a4(): void
    {
        $o = $this->order();
        foreach ([[], ['slip' => 1]] as $extra) {
            $html = $this->get(route('admin.invoices', ['ids' => $o->id, 'autoprint' => 0] + $extra))->assertOk()->getContent();
            $this->assertStringContainsString('size: A4 portrait', $html);
            $this->assertStringNotContainsString('A5', $html);
        }
    }
}
