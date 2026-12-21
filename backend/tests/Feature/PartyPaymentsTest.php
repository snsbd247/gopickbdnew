<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\SaleResource\Pages\ListSales;
use App\Filament\Resources\SupplierResource;
use App\Models\Account;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\PurchaseReturnService;
use App\Services\Inventory\PurchaseService;
use App\Services\Inventory\StockService;
use App\Services\Payments\CustomerPayments;
use App\Services\Payments\SupplierPayments;
use App\Services\Sales\StoreSales;
use App\Services\Wallet\WalletService;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** v1.36.0: ইনভয়েস/কাস্টমার ধরে টাকা নেয়া (পুরনো বিল আগে), সাপ্লায়ারকে টাকা দেয়া, প্রোফাইল, স্টেটমেন্ট, সাপ্লায়ারকে মাল ফেরত */
class PartyPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $shop;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['store_sales' => true, 'pos' => true, 'due_book' => true, 'purchases' => true, 'accounting' => true]);
        $this->shop = app(StockService::class)->defaultWarehouse();
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
    }

    /** বাকিতে বিক্রি (কোনো টাকা না নিয়ে) — মোট = $price */
    private function dueSale(float $price, string $phone = '01811000222', int $minutesAgo = 0): Order
    {
        $p = Product::factory()->create(['price' => $price, 'stock' => 5, 'cost_price' => 100]);
        $this->travel(-$minutesAgo)->minutes();
        $o = app(StoreSales::class)->create([
            'phone' => $phone, 'name' => 'Rahim Uddin', 'warehouse_id' => $this->shop->id,
            'items' => [['product_id' => $p->id, 'qty' => 1]], 'payments' => [],
        ], $this->mgr);
        $this->travelBack();

        return $o->fresh();
    }

    private function bal(string $key): float
    {
        return (float) JournalLine::where('account_id', Account::where('system_key', $key)->value('id'))->sum(\DB::raw('debit - credit'));
    }

    public function test_owners_example_12000_pays_oldest_bills_first(): void
    {
        $bills = [];
        foreach ([2000, 5000, 3000, 6000, 4000] as $i => $amt) {
            $bills[] = $this->dueSale($amt, minutesAgo: 50 - $i * 10);
        }
        $c = Customer::where('phone', '01811000222')->firstOrFail();
        $this->assertEquals(20000, \App\Services\Pos\PosService::customerDue($c));

        // প্রিভিউ = আসল হিসাব
        $plan = app(CustomerPayments::class)->preview($c, 12000);
        $this->assertSame([2000.0, 5000.0, 3000.0, 2000.0, 0.0], array_map(fn ($r) => $r['take'], $plan['rows']));
        $this->assertSame([0.0, 0.0, 0.0, 4000.0, 4000.0], array_map(fn ($r) => $r['left'], $plan['rows']));

        $r = app(CustomerPayments::class)->receive($c, 12000, 'cash', null, 'Paid at shop', $this->mgr);

        $this->assertEquals(12000, $r['applied']);
        $this->assertEquals(0, $r['advance']);
        $this->assertCount(4, $r['payments']);
        $this->assertSame(['paid', 'paid', 'paid', 'partial', 'unpaid'], array_map(fn (Order $o) => $o->fresh()->payment_status, $bills));
        $this->assertEquals(4000, $bills[3]->fresh()->posDue());
        $this->assertEquals(4000, $bills[4]->fresh()->posDue());
        $this->assertEquals(8000, \App\Services\Pos\PosService::customerDue($c));
        // সব লাইনে একই মানি রিসিট
        $this->assertSame(1, OrderPayment::whereNotNull('receipt_no')->distinct()->count('receipt_no'));
        $this->assertMatchesRegularExpression('/^MR-\d{4}-0001$/', $r['receipt_no']);
        $this->assertEquals(12000, $this->bal('cash'));
        $this->assertEquals(8000, $this->bal('customer_receivable'));

        // রসিদ প্রিন্ট
        $this->actingAs($this->mgr)->get(route('admin.payments.receipt', ['no' => $r['receipt_no']]))
            ->assertOk()->assertSee('MONEY RECEIPT')->assertSee($bills[3]->order_no)->assertDontSee($bills[4]->order_no);
    }

    public function test_extra_goes_to_wallet_only_when_wallet_is_on(): void
    {
        $this->dueSale(2000);
        $c = Customer::where('phone', '01811000222')->firstOrFail();

        Modules::save(['wallet' => false]);
        $msg = null;
        try {
            app(CustomerPayments::class)->receive($c, 2500, 'cash', null, null, $this->mgr);
        } catch (RuntimeException $e) {
            $msg = $e->getMessage();
        }
        $this->assertStringContainsString('more than the due', (string) $msg);
        $this->assertSame(0, OrderPayment::where('is_due_collection', true)->count());

        Modules::save(['wallet' => true]);
        $r = app(CustomerPayments::class)->receive($c, 2500, 'bkash', 'TRX9', null, $this->mgr);
        $this->assertEquals(2000, $r['applied']);
        $this->assertEquals(500, $r['advance']);
        $this->assertEquals(500, app(WalletService::class)->balanceOf($c));
        $this->assertEquals(0, \App\Services\Pos\PosService::customerDue($c));

        // স্টেটমেন্ট: অগ্রিম এলো, ওয়ালেটে গেল — বাকি 0
        $l = app(\App\Services\Ledger\PartyLedger::class)->customer($c, now()->startOfYear()->toDateString(), now()->toDateString());
        $this->assertEquals(0, $l['closing']);
        $this->assertTrue($l['rows']->contains(fn ($row) => str_starts_with($row->text, 'Advance received')));
    }

    public function test_receive_on_one_invoice_and_sales_list_icon(): void
    {
        $old = $this->dueSale(3000, minutesAgo: 30);
        $new = $this->dueSale(1000);

        // পুরনোটা নয়, যেটা বাছাই হলো সেটাতেই
        $p = app(CustomerPayments::class)->receiveOnInvoice($new, 400, 'card', 'POS-55', null, $this->mgr);
        $this->assertSame([3000.0, 600.0], [$old->fresh()->posDue(), $new->fresh()->posDue()]);
        $this->assertSame('partial', $new->fresh()->payment_status);
        $this->assertNotNull($p->receipt_no);

        $this->expectExceptionMessage('more than the due');
        try {
            app(CustomerPayments::class)->receiveOnInvoice($new, 700, 'cash', null, null, $this->mgr);
        } finally {
            $this->actingAs($this->mgr);
            Livewire::test(ListSales::class)
                ->assertTableActionVisible('receivePayment', $new)
                ->callTableAction('receivePayment', $new, ['amount' => 600, 'method' => 'cash'])
                ->assertHasNoTableActionErrors();
            $this->assertSame('paid', $new->fresh()->payment_status);
            Livewire::test(ListSales::class)->assertTableActionHidden('receivePayment', $new->fresh());
        }
    }

    public function test_customer_profile_tabs_and_statement_downloads(): void
    {
        $this->dueSale(2000);
        $c = Customer::where('phone', '01811000222')->firstOrFail();
        $this->actingAs($this->mgr);

        $this->get(CustomerResource::getUrl('view', ['record' => $c]))->assertOk()
            ->assertSee('Total bought')->assertSee('Due now')->assertSee('Sales history')->assertSee('Payment history')->assertSee('Statement');

        $this->get(route('admin.statement', ['type' => 'customer', 'id' => $c->id]))->assertOk()->assertSee('STATEMENT')->assertSee('Opening balance');
        $csv = $this->get(route('admin.statement', ['type' => 'customer', 'id' => $c->id, 'format' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('content-type'));
        $this->assertStringContainsString('Opening balance', $csv->streamedContent());

        Livewire::test(CustomerResource\RelationManagers\StatementRelationManager::class, ['ownerRecord' => $c, 'pageClass' => CustomerResource\Pages\ViewCustomer::class])
            ->assertOk()->assertSee('Closing balance');
        // প্রতিটা ট্যাব খোলে (টেবিলের query ঠিক আছে)
        foreach ([CustomerResource\RelationManagers\SalesRelationManager::class, CustomerResource\RelationManagers\OrdersRelationManager::class,
            CustomerResource\RelationManagers\ReturnsRelationManager::class, CustomerResource\RelationManagers\PaymentsRelationManager::class] as $rm) {
            Livewire::test($rm, ['ownerRecord' => $c, 'pageClass' => CustomerResource\Pages\ViewCustomer::class])->assertOk();
        }
        Livewire::test(CustomerResource\RelationManagers\SalesRelationManager::class, ['ownerRecord' => $c, 'pageClass' => CustomerResource\Pages\ViewCustomer::class])
            ->assertCanSeeTableRecords(Order::where('customer_id', $c->id)->get())
            ->assertTableActionVisible('receivePayment', Order::where('customer_id', $c->id)->first());
    }

    private function receivedPurchase(Supplier $s, float $unit, int $qty, string $date, bool $serial = false): Purchase
    {
        $prod = Product::factory()->create(['price' => $unit * 2, 'stock' => 0, 'track_serial' => $serial]);
        $p = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $s->id, 'warehouse_id' => $this->shop->id,
            'purchase_date' => $date, 'status' => Purchase::DRAFT, 'subtotal' => 0, 'total' => 0]);
        PurchaseItem::create(['purchase_id' => $p->id, 'product_id' => $prod->id, 'description' => $prod->name, 'qty' => $qty,
            'unit_cost' => $unit, 'line_total' => $unit * $qty, 'serials' => $serial ? implode("\n", array_map(fn ($i) => 'SN-'.$p->id.'-'.$i, range(1, $qty))) : null]);
        app(PurchaseService::class)->recalc($p);

        return app(PurchaseService::class)->receive($p, $this->mgr);
    }

    public function test_supplier_fifo_payment_and_profile(): void
    {
        $s = Supplier::create(['name' => 'Dhaka Traders']);
        $a = $this->receivedPurchase($s, 1000, 3, now()->subDays(5)->toDateString()); // 3000
        $b = $this->receivedPurchase($s, 500, 4, now()->subDay()->toDateString());   // 2000

        $r = app(SupplierPayments::class)->pay($s, 4000, null, 'CHQ-1', null, $this->mgr);
        $this->assertSame([3000.0, 1000.0], [(float) $a->fresh()->paid, (float) $b->fresh()->paid]);
        $this->assertEquals(1000, $s->fresh()->due());
        $this->assertMatchesRegularExpression('/^PV-/', $r['receipt_no']);

        $this->expectException(RuntimeException::class);
        try {
            app(SupplierPayments::class)->pay($s, 1500, null, null, null, $this->mgr);
        } finally {
            $this->actingAs($this->mgr);
            $this->get(SupplierResource::getUrl('view', ['record' => $s]))->assertOk()->assertSee('Total purchased')->assertSee('Purchase history');
            foreach ([SupplierResource\RelationManagers\PurchasesRelationManager::class, SupplierResource\RelationManagers\ReturnsRelationManager::class,
                SupplierResource\RelationManagers\PaymentsRelationManager::class, SupplierResource\RelationManagers\StatementRelationManager::class] as $rm) {
                Livewire::test($rm, ['ownerRecord' => $s, 'pageClass' => SupplierResource\Pages\ViewSupplier::class])->assertOk();
            }
            $this->get(\App\Filament\Resources\ChequeResource::getUrl())->assertOk();
            $this->get(\App\Filament\Resources\CustomerGroupResource::getUrl())->assertOk();
            $this->get(route('admin.payments.receipt', ['no' => $r['receipt_no']]))->assertOk()->assertSee('PAYMENT VOUCHER')->assertSee($a->purchase_no);
            $this->get(route('admin.statement', ['type' => 'supplier', 'id' => $s->id]))->assertOk()->assertSee('Dhaka Traders');
        }
    }

    public function test_purchase_return_takes_stock_out_and_lowers_due(): void
    {
        Modules::save(['serials' => true]);
        $s = Supplier::create(['name' => 'Gadget House']);
        $p = $this->receivedPurchase($s, 1000, 3, now()->toDateString(), serial: true); // 3000, বাকি
        $item = $p->items()->first();
        $svc = app(PurchaseReturnService::class);
        $this->assertSame([$item->id => 3.0], $svc->returnable($p));

        // সিরিয়াল না বাছলে হবে না
        try {
            $svc->create($p, [['purchase_item_id' => $item->id, 'qty' => 1]], 'Damaged', null, $this->mgr);
            $this->fail('serial needed');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('serial', $e->getMessage());
        }

        $code = 'SN-'.$p->id.'-2';
        $r = $svc->create($p, [['purchase_item_id' => $item->id, 'qty' => 1, 'serials' => [$code]]], 'Damaged', null, $this->mgr);
        $this->assertEquals(1000, $r->amount);
        $this->assertEquals(0, $r->refund_amount);
        $this->assertEquals(2000, $p->fresh()->due());
        $this->assertEquals(2000, $s->fresh()->due());
        $this->assertSame(2.0, app(StockService::class)->qtyIn($this->shop->id, $item->product_id));
        $this->assertSame(1, StockMovement::where('type', 'supplier_return')->count());
        $this->assertSame(\App\Models\ProductSerial::RETURNED_SUPPLIER, \App\Models\ProductSerial::where('serial', $code)->value('status'));
        $this->assertSame([$item->id => 2.0], $svc->returnable($p->fresh()));

        // পুরো শোধের পর ফেরত: সাপ্লায়ার টাকা ফেরত দেয়
        app(PurchaseService::class)->pay($p->fresh(), 2000, null, null, $this->mgr);
        $cash = Account::where('system_key', 'cash')->value('id');
        $r2 = $svc->create($p->fresh(), [['purchase_item_id' => $item->id, 'qty' => 1, 'serials' => ['SN-'.$p->id.'-3']]], null, $cash, $this->mgr);
        $this->assertEquals(1000, $r2->refund_amount);
        $this->assertEquals(0, $p->fresh()->due());
        $this->assertEquals(0, $this->bal('supplier_payable'));

        // বেশি ফেরত নয়
        try {
            $svc->create($p->fresh(), [['purchase_item_id' => $item->id, 'qty' => 2, 'serials' => ['SN-'.$p->id.'-1', 'x']]], null, null, $this->mgr);
            $this->fail('too many');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('at most 1', $e->getMessage());
        }

        $l = app(\App\Services\Ledger\PartyLedger::class)->supplier($s, now()->startOfYear()->toDateString(), now()->toDateString());
        $this->assertEquals(0, $l['closing']);
        $this->actingAs($this->mgr)->get(route('admin.purchase-returns.print', ['id' => $r->id]))->assertOk()->assertSee('PURCHASE RETURN')->assertSee($code);
    }
}
