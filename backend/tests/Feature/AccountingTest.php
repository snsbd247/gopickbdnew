<?php

namespace Tests\Feature;

use App\Filament\Pages\AccountingReports as ReportsPage;
use App\Filament\Pages\AccountingSettings;
use App\Filament\Pages\OpeningBalances;
use App\Filament\Resources\AccountResource;
use App\Filament\Resources\JournalEntryResource;
use App\Filament\Resources\JournalEntryResource\Pages\CreateJournalEntry;
use App\Models\DeliveryZone;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AccountingReports;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Inventory\PurchaseService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** ফেজ ১০ — Accounting */
class AccountingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private ChartOfAccounts $coa;
    private Ledger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->coa = app(ChartOfAccounts::class);
        $this->coa->ensure();
        $this->ledger = app(Ledger::class);
    }

    private function bal(string $key): float
    {
        return $this->ledger->balance($this->coa->get($key));
    }

    private function order(array $meta = [], float $price = 1000, ?float $cost = 600): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);
        $p = Product::factory()->create(['price' => $price, 'sale_price' => null, 'stock' => 10, 'cost_price' => $cost]);

        return app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => '0171'.random_int(1000000, 9999999), 'address' => 'Mirpur 10, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE, $meta);
    }

    private function deliver(Order $o): Order
    {
        $s = app(OrderStatusService::class);
        foreach ([Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED] as $to) {
            $o = $s->change($o, $to);
        }

        return $o;
    }

    public function test_ledger_rules(): void
    {
        $cash = $this->coa->get('cash');
        $sales = $this->coa->get('sales');

        $e = $this->ledger->post('2026-12-01', [['account' => $cash, 'debit' => 500], ['account' => $sales, 'credit' => 500]], ['narration' => 'Cash sale']);
        $this->assertStringStartsWith('JV-2612-', $e->entry_no);
        $this->assertSame(500.0, $this->ledger->balance($cash));

        foreach ([
            [['account' => $cash, 'debit' => 500], ['account' => $sales, 'credit' => 400]],          // মেলে না
            [['account' => $cash, 'debit' => 500]],                                                     // এক লাইন
            [['account' => $this->coa->get('grp_assets'), 'debit' => 1], ['account' => $sales, 'credit' => 1]], // গ্রুপ
        ] as $bad) {
            try {
                $this->ledger->post('2026-12-01', $bad);
                $this->fail('should have failed');
            } catch (AccountingException) {
                $this->assertTrue(true);
            }
        }

        // ধরনের নিয়ম: Payment-এ ক্যাশ/ব্যাংক ক্রেডিট লাগে
        $this->expectException(AccountingException::class);
        $this->ledger->post('2026-12-01', [['account' => $cash, 'debit' => 10], ['account' => $sales, 'credit' => 10]], ['type' => 'payment']);
    }

    public function test_lock_date_blocks_old_entries_and_reversal_corrects(): void
    {
        $cash = $this->coa->get('cash');
        $cap = $this->coa->get('capital');
        $e = $this->ledger->post('2026-11-10', [['account' => $cash, 'debit' => 1000], ['account' => $cap, 'credit' => 1000]]);
        app(SettingsRepository::class)->set(Ledger::LOCK_KEY, '2026-11-30');

        $this->assertFalse(JournalEntryResource::editable($e));
        try {
            $this->ledger->post('2026-11-15', [['account' => $cash, 'debit' => 1], ['account' => $cap, 'credit' => 1]]);
            $this->fail('locked');
        } catch (AccountingException) {
        }
        $rev = $this->ledger->reverse($e, 'mistake');
        $this->assertFalse($this->ledger->isLocked($rev->entry_date)); // লকের পরে (আজ)
        $this->assertSame(0.0, $this->ledger->balance($cash));
        $this->assertTrue($e->fresh()->is_reversed);
    }

    public function test_order_lifecycle_posts_sales_cogs_cod_and_return(): void
    {
        $o = $this->deliver($this->order());   // ১০০০ + ডেলিভারি ৬০, কেনা দাম ৬০০
        Shipment::create(['order_id' => $o->id, 'courier' => 'pathao', 'cod_amount' => 1060, 'delivery_fee' => 70, 'sent_at' => now()]);

        $o = $o->fresh();
        $this->assertSame(1000.0, $this->bal('sales'));
        $this->assertSame(60.0, $this->bal('delivery_income'));
        $this->assertSame(600.0, $this->bal('cogs'));
        $this->assertSame(-600.0, $this->bal('inventory'));
        $this->assertSame(1060.0, $this->bal('customer_receivable')); // শিপমেন্ট ডেলিভারির পরে বানানো
        $this->assertSame(1, JournalEntry::where('source_event', 'order.delivered')->count());

        // ডেলিভারির পর রিটার্ন → উল্টো এন্ট্রি
        app(OrderStatusService::class)->change($o, Order::RETURNED);
        $this->assertSame(0.0, $this->bal('sales'));
        $this->assertSame(0.0, $this->bal('cogs'));

        // কুরিয়ারের COD
        $o2 = $this->order();
        Shipment::create(['order_id' => $o2->id, 'courier' => 'pathao', 'courier_name' => 'Pathao', 'cod_amount' => 1060, 'delivery_fee' => 70, 'sent_at' => now()]);
        $this->deliver($o2);
        $this->assertSame(1060.0, $this->bal('courier_receivable'));
        $s = $o2->shipments()->first();
        $s->update(['cod_settled' => true, 'cod_settled_at' => now()]);
        $this->assertSame(0.0, $this->bal('courier_receivable'));
        $this->assertSame(990.0, $this->bal('bank'));
        $this->assertSame(70.0, $this->bal('courier_fees'));
        $s->update(['cod_settled' => false]);          // Undo
        $this->assertSame(1060.0, $this->bal('courier_receivable'));
        $s->update(['cod_settled' => true]);           // আবার
        $this->assertSame(0.0, $this->bal('courier_receivable'));
    }

    public function test_bkash_advance_purchase_supplier_payment_and_expense(): void
    {
        $o = $this->order();
        Payment::create(['order_id' => $o->id, 'method' => 'bkash_pgw', 'purpose' => 'delivery_charge', 'amount' => 60, 'status' => Payment::INITIATED])
            ->update(['status' => Payment::COMPLETED, 'trx_id' => 'TRX1']);
        $o->update(['advance_paid' => 60]);
        $this->assertSame(60.0, $this->bal('bkash'));
        $this->assertSame(60.0, $this->bal('customer_advance'));
        $this->deliver($o->fresh());
        $this->assertSame(0.0, $this->bal('customer_advance'));
        $this->assertSame(1000.0, $this->bal('customer_receivable'));

        $sup = Supplier::create(['name' => 'Tangail Weavers']);
        $p = Purchase::create(['purchase_no' => 'PO-1', 'supplier_id' => $sup->id, 'purchase_date' => now(), 'status' => Purchase::DRAFT, 'subtotal' => 5000, 'total' => 5000]);
        $p->items()->create(['description' => 'Bed sheet', 'qty' => 10, 'unit_cost' => 500, 'line_total' => 5000]);
        app(PurchaseService::class)->receive($p);
        $this->assertSame(5000.0, $this->bal('supplier_payable'));
        app(PurchaseService::class)->pay($p->fresh(), 2000, $this->coa->get('cash')->id, 'cash memo');
        $this->assertSame(3000.0, $this->bal('supplier_payable'));
        $this->assertSame(2000.0, (float) $p->fresh()->paid);
        $this->assertSame(1, $p->payments()->count());

        $cat = ExpenseCategory::firstOrCreate(['name' => 'Facebook ads']);
        $ex = Expense::create(['expense_category_id' => $cat->id, 'expense_date' => now(), 'amount' => 800, 'method' => 'bkash']);
        $ads = $this->coa->forExpenseCategory($cat);
        $this->assertSame(800.0, $this->ledger->balance($ads));
        $ex->update(['amount' => 500]);
        $this->assertSame(500.0, $this->ledger->balance($ads));
        $ex->delete();
        $this->assertSame(0.0, $this->ledger->balance($ads));

        // ট্রায়াল ব্যালেন্স সবসময় মেলে
        $tb = app(AccountingReports::class)->trialBalance(now()->toDateString());
        $this->assertSame($tb['debit'], $tb['credit']);
    }

    public function test_vat_inclusive_and_exclusive(): void
    {
        $s = app(SettingsRepository::class);
        $s->set('tax.vat_enabled', '1');
        $s->set('tax.vat_rate', '15');
        $s->set('tax.vat_inclusive', '1');
        $o = $this->order();
        $this->assertSame(1060.0, (float) $o->total);          // দাম VAT-সহ — মোট বদলায় না
        $this->assertSame(130.43, (float) $o->vat_amount);
        $this->deliver($o);
        $this->assertSame(130.43, $this->bal('vat_payable'));
        $this->assertSame(869.57, $this->bal('sales'));

        $s->set('tax.vat_inclusive', '0');
        $o2 = $this->order();
        $this->assertSame(1210.0, (float) $o2->total);         // ১৫% যোগ
        $this->assertSame(150.0, (float) $o2->vat_amount);
    }

    public function test_reports_opening_balances_and_year_close(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(OpeningBalances::class)
            ->set('data.date', '2026-07-01')
            ->set('data.lines', [
                ['account_id' => $this->coa->get('cash')->id, 'amount' => 20000],
                ['account_id' => $this->coa->get('supplier_payable')->id, 'amount' => 5000],
            ])->call('save');
        $this->assertSame(20000.0, $this->bal('cash'));
        $this->assertSame(15000.0, $this->bal('opening_equity'));

        $this->deliver($this->order());
        $r = app(AccountingReports::class);
        $pl = $r->profitLoss('2026-07-01', now()->toDateString());
        $this->assertSame(1060.0, $pl['total_income']);
        $this->assertSame(460.0, $pl['net']);
        $bs = $r->balanceSheet(now()->toDateString());
        $this->assertEqualsWithDelta($bs['total_assets'], $bs['total_liabilities'] + $bs['total_equity'], 0.01);

        foreach (array_keys(ReportsPage::REPORTS) as $k) {
            $this->get(ReportsPage::getUrl(['r' => $k]))->assertOk();
        }
        $this->get(AccountResource::getUrl())->assertOk()->assertSee('Chart of accounts');
        $this->get(JournalEntryResource::getUrl())->assertOk()->assertSee('Vouchers');
        $this->get(AccountingSettings::getUrl())->assertOk();
        $this->get(route('admin.print', ['type' => 'voucher', 'id' => JournalEntry::first()->id]))->assertOk();

        $closing = $r->closeYear(now()->toDateString());
        $this->assertSame('closing', $closing->type);
        $this->assertSame(0.0, $this->bal('sales'));
        $this->assertSame(460.0, $this->bal('retained_earnings'));
        $this->assertTrue($this->ledger->isLocked(now()));
    }

    public function test_manual_voucher_from_admin_and_module_off(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(CreateJournalEntry::class)
            ->fillForm(['type' => 'payment', 'entry_date' => now()->toDateString(), 'narration' => 'Shop rent', 'lines' => [
                ['account_id' => $this->coa->get('salaries')->id, 'debit' => 3000, 'credit' => null, 'memo' => null],
                ['account_id' => $this->coa->get('cash')->id, 'debit' => null, 'credit' => 3000, 'memo' => null],
            ]])->call('create')->assertHasNoFormErrors();
        $e = JournalEntry::where('type', 'payment')->first();
        $this->assertStringStartsWith('PV-', $e->entry_no);
        $this->assertSame(-3000.0, $this->bal('cash'));

        \App\Support\Modules::save(['accounting' => false]);
        $this->get(JournalEntryResource::getUrl())->assertForbidden();
        $this->deliver($this->order());
        $this->assertSame(0, JournalEntry::where('type', 'auto')->count()); // বন্ধ থাকলে অটো-এন্ট্রি নেই
    }
}
