<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Due\DueBook;
use App\Services\Inventory\PurchaseReturnService;
use App\Services\Inventory\PurchaseService;
use App\Services\Inventory\StockService;
use App\Services\Ledger\PartyLedger;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Payments\CustomerPayments;
use App\Services\Report\MisReport;
use App\Services\Report\ReportService;
use App\Services\Returns\ReturnService;
use App\Services\Sales\StoreSales;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/** হিসাব/রিপোর্টের ভুল ঠিক (অডিট 2026-12-24): ডাবল ওয়ালেট, দোকানের বিক্রি, নিট বিক্রি, রিটার্ন, COD সেটেল, landed দাম */
class AccountingReportFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private int $wh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['accounting' => true, 'returns' => true, 'pos' => true, 'store_sales' => true, 'due_book' => true, 'purchases' => true]);
        app(ChartOfAccounts::class)->ensure();
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_SUPER_ADMIN);
        $this->wh = app(StockService::class)->defaultWarehouse()->id;
    }

    private function bal(string $key): float
    {
        return round((float) JournalLine::where('account_id', Account::where('system_key', $key)->value('id'))->sum(\DB::raw('debit - credit')), 2);
    }

    private function assertBooksBalance(): void
    {
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, 'Unbalanced '.$e->entry_no);
        }
    }

    /** দোকানের বিক্রি (store), টাকা $paid নগদে */
    private function shopSale(array $lines, float $paid = 0, string $phone = '01811000222'): Order
    {
        return app(StoreSales::class)->create([
            'phone' => $phone, 'name' => 'Rahim Uddin', 'warehouse_id' => $this->wh,
            'items' => $lines, 'payments' => $paid > 0 ? [['method' => 'cash', 'amount' => $paid]] : [],
        ], $this->mgr)->fresh();
    }

    private function online(array $lines): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);

        return app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => '0171'.random_int(1000000, 9999999), 'address' => 'Mirpur 10, Dhaka', 'delivery_zone_id' => $zone->id,
            'items' => $lines,
        ], Order::SOURCE_WEBSITE);
    }

    private function to(Order $o, array $statuses): Order
    {
        foreach ($statuses as $s) {
            $o = app(OrderStatusService::class)->change($o, $s);
        }

        return $o->fresh('items');
    }

    public function test_mis_dues_count_wallet_once_and_store_sales_are_shop_sales(): void
    {
        $p = Product::factory()->create(['price' => 1000, 'stock' => 5, 'cost_price' => 600]);
        $o = $this->shopSale([['product_id' => $p->id, 'qty' => 1]], 300);
        // ওয়ালেট থেকে ২০০ (POS-এর মতো: wallet_used + method=wallet লাইন)
        OrderPayment::create(['order_id' => $o->id, 'method' => 'wallet', 'amount' => 200]);
        $o->forceFill(['wallet_used' => 200])->save();
        $this->assertSame(500.0, $o->fresh()->posDue());

        $r = new MisReport;
        $dues = $r->run('customers', 'dues');
        $this->assertEquals(500, $dues['total']['due']); // আগে ৩০০ (ওয়ালেট দুবার বাদ)
        $this->assertEquals(500, round((float) DueBook::totals()['due'], 2));

        $daily = $r->run('sales', 'daily');
        $this->assertEquals(1000, $daily['total']['pos']); // store = দোকানের বিক্রি
        $this->assertEquals(0, $daily['total']['web']);
        $cards = collect($r->run('summary', 'overview')['cards'])->keyBy(0);
        $this->assertEquals(1000, $cards['Shop (POS)'][1]);
        $this->assertEquals(500, $cards['Customer dues'][1]);
    }

    public function test_gross_profit_uses_net_sales_and_sale_time_cost(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 10, 'cost_price' => 300]);
        $o = $this->to($this->online([['product_id' => $p->id, 'qty' => 2]]), [Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED]);
        $this->assertEquals(1060, $o->total);
        $this->assertSame(1000.0, -$this->bal('sales'));

        $r = new MisReport;
        $profit = $r->run('money', 'profit');
        $this->assertEquals(1000, $profit['total']['sales']); // ডেলিভারি চার্জ বাদ, বইয়ের Sales-এর সমান
        $this->assertEquals(400, $profit['total']['gross']);
        $cards = collect($r->run('summary', 'overview')['cards'])->keyBy(0);
        $this->assertEquals(1060, $cards['Sales'][1]);
        $this->assertEquals(400, $cards['Gross profit'][1]);

        // পরে কেনা দাম বদলালেও লাভ বিক্রির সময়ের দামে
        $p->forceFill(['cost_price' => 450])->saveQuietly();
        $this->assertEquals(600, (new ReportService(now()->startOfMonth()->toDateString(), now()->toDateString()))->profit()['cogs']);
    }

    public function test_partial_return_on_credit_sale_lowers_due_and_statement(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 5, 'cost_price' => 300]);
        $o = $this->shopSale([['product_id' => $p->id, 'qty' => 2]]); // ১০০০ বাকিতে
        $c = Customer::find($o->customer_id);
        $this->assertSame(1000.0, $o->posDue());

        $svc = app(ReturnService::class);
        $r = $svc->create($o, [['order_item_id' => $o->items->first()->id, 'qty' => 1]], 'other', null, [], 'admin', 'customer', $this->mgr);
        $svc->receive($r, $this->wh, [], $this->mgr);
        $svc->complete($r->fresh(), 'none');

        $this->assertSame(500.0, $o->fresh()->posDue());
        $this->assertEquals(500, round((float) DueBook::totals()['due'], 2));
        $this->assertEquals(500, (new MisReport)->run('customers', 'dues')['total']['due']);
        $st = app(PartyLedger::class)->customer($c, now()->subDay()->toDateString(), now()->toDateString());
        $this->assertEquals(500, $st['closing']);
        $this->assertTrue($st['rows']->contains(fn ($row) => str_starts_with($row->text, 'Items returned')));
        $this->assertBooksBalance();
    }

    public function test_statement_nets_to_zero_for_refunded_partial_and_full_return(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 5, 'cost_price' => 300]);
        $o = $this->shopSale([['product_id' => $p->id, 'qty' => 2]], 1000); // নগদে পুরো
        $c = Customer::find($o->customer_id);
        $svc = app(ReturnService::class);
        $r = $svc->create($o, [['order_item_id' => $o->items->first()->id, 'qty' => 1]], 'other', null, [], 'admin', 'customer', $this->mgr);
        $svc->receive($r, $this->wh, [], $this->mgr);
        $svc->complete($r->fresh(), 'cash', 500);

        $range = [now()->subDay()->toDateString(), now()->toDateString()];
        $this->assertEquals(0, app(PartyLedger::class)->customer($c, ...$range)['closing']);
        $this->assertSame(0.0, $o->fresh()->posDue());

        // এরপর পুরো অর্ডার Returned → বাকি মালের রিটার্ন, টাকা ফেরত → শূন্য
        $this->to($o, [Order::RETURNED]);
        $r2 = ReturnRequest::where('order_id', $o->id)->where('id', '!=', $r->id)->firstOrFail();
        $this->assertEquals(1, (float) $r2->items->sum('qty'));
        $svc->receive($r2, $this->wh, [], $this->mgr);
        $svc->complete($r2->fresh(), 'cash', 500);
        $this->assertEquals(0, app(PartyLedger::class)->customer($c, ...$range)['closing']);
        $sum = CustomerPayments::summary($c->fresh());
        $this->assertEquals(0, $sum['bought']);
        $this->assertEquals(0, $sum['paid']); // ফেরত দেয়া বিলের টাকা "paid"-এ নয়
        $this->assertEquals(1000, $sum['refunded']);
    }

    public function test_partial_return_then_whole_order_returned_restocks_rest_and_books_once(): void
    {
        $a = Product::factory()->create(['price' => 500, 'stock' => 10, 'cost_price' => 300]);
        $b = Product::factory()->create(['price' => 400, 'stock' => 10, 'cost_price' => 200]);
        $o = $this->shopSale([['product_id' => $a->id, 'qty' => 2], ['product_id' => $b->id, 'qty' => 2]], 1800);
        $inv0 = $this->bal('inventory');
        $ia = $o->items->firstWhere('product_id', $a->id);
        $ib = $o->items->firstWhere('product_id', $b->id);
        $svc = app(ReturnService::class);

        // আংশিক: A×1 ভালো, B×1 নষ্ট; রিফান্ড ৯০০ বিকাশে
        $r1 = $svc->create($o, [['order_item_id' => $ia->id, 'qty' => 1], ['order_item_id' => $ib->id, 'qty' => 1]], 'quality', null, [], 'admin', 'customer', $this->mgr);
        $items = $r1->items->keyBy('product_id');
        $svc->receive($r1, $this->wh, [$items[$a->id]->id => 'restock', $items[$b->id]->id => 'damaged'], $this->mgr);

        // রিফান্ডের ধাপ বাকি থাকলে পুরো Returned করা যায় না
        try {
            $this->to($o, [Order::RETURNED]);
            $this->fail('should be blocked');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString($r1->return_no, $e->getMessage());
        }
        $svc->complete($r1->fresh(), 'bkash', 900, null, 'TRX1');

        $this->to($o, [Order::RETURNED]);
        $r2 = ReturnRequest::where('order_id', $o->id)->where('id', '!=', $r1->id)->with('items')->firstOrFail();
        $this->assertEquals(['a' => 1, 'b' => 1], ['a' => (float) $r2->items->firstWhere('product_id', $a->id)->qty, 'b' => (float) $r2->items->firstWhere('product_id', $b->id)->qty]);
        $svc->receive($r2, $this->wh, [], $this->mgr);
        $svc->complete($r2->fresh(), 'cash', 900);

        $this->assertSame(10, (int) $a->fresh()->stock);
        $this->assertSame(9, (int) $b->fresh()->stock); // ১টা নষ্ট
        $this->assertSame(0.0, $this->bal('sales'));
        $this->assertSame(0.0, $this->bal('sales_returns'));
        $this->assertSame(200.0, $this->bal('cogs'));             // শুধু নষ্ট মালের খরচ
        $this->assertSame(round($inv0 + 800, 2), $this->bal('inventory')); // নষ্ট বাদে সব মাল ফেরত (A×2 + B×1)
        $this->assertSame(0.0, $this->bal('customer_receivable'));
        $this->assertSame(0.0, $this->bal('customer_advance'));
        $this->assertSame(0.0, $this->bal('cash') + $this->bal('bkash'));
        $this->assertBooksBalance();
    }

    public function test_return_after_cod_settled_moves_money_to_customer_advance(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 10, 'cost_price' => 300]);
        $o = $this->to($this->online([['product_id' => $p->id, 'qty' => 2]]), [Order::CONFIRMED]);
        $s = Shipment::create(['order_id' => $o->id, 'courier' => 'pathao', 'courier_name' => 'Pathao', 'cod_amount' => 1060, 'delivery_fee' => 70, 'sent_at' => now()]);
        $o = $this->to($o, [Order::SHIPPED, Order::DELIVERED]);
        $s->update(['cod_settled' => true, 'cod_settled_at' => now()]);
        $this->assertSame(0.0, $this->bal('courier_receivable'));

        $this->to($o, [Order::RETURNED]);
        $this->assertSame(0.0, $this->bal('courier_receivable'));   // আগে −১০৬০ হতো
        $this->assertSame(-1060.0, $this->bal('customer_advance'));  // কাস্টমারকে ফেরত দেয়ার দেনা

        $svc = app(ReturnService::class);
        $r = ReturnRequest::where('order_id', $o->id)->firstOrFail();
        $svc->receive($r, $this->wh, [], $this->mgr);
        $svc->complete($r->fresh(), 'cash', 1060);
        $this->assertSame(0.0, $this->bal('customer_advance'));
        $this->assertSame(0.0, $this->bal('sales'));
        $this->assertSame(0.0, $this->bal('cogs'));
        $this->assertSame(10, (int) $p->fresh()->stock);
        $this->assertBooksBalance();
    }

    public function test_supplier_return_uses_landed_cost_like_the_receipt(): void
    {
        $s = Supplier::create(['name' => 'Dhaka Traders']);
        $prod = Product::factory()->create(['price' => 300, 'stock' => 0]);
        $p = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $s->id, 'warehouse_id' => $this->wh,
            'purchase_date' => now()->toDateString(), 'status' => Purchase::DRAFT, 'subtotal' => 0, 'total' => 0, 'other_cost' => 100]);
        $item = PurchaseItem::create(['purchase_id' => $p->id, 'product_id' => $prod->id, 'description' => $prod->name, 'qty' => 10, 'unit_cost' => 100, 'line_total' => 1000]);
        app(PurchaseService::class)->recalc($p);
        $p = app(PurchaseService::class)->receive($p->fresh(), $this->mgr);
        $this->assertSame(1100.0, $this->bal('inventory'));

        $r = app(PurchaseReturnService::class)->create($p, [['purchase_item_id' => $item->id, 'qty' => 5]], 'Wrong size', null, $this->mgr);
        $this->assertEquals(550, $r->amount);                         // ১১০ × ৫
        $this->assertSame(550.0, $this->bal('inventory'));           // বাকি ৫টার landed দাম
        $this->assertSame(-550.0, $this->bal('supplier_payable'));
        $this->assertEquals(110, StockMovement::where('type', 'supplier_return')->value('unit_cost'));
        $this->assertBooksBalance();
    }
}
