<?php

namespace Tests\Feature;

use App\Models\Cheque;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductGroupPrice;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Services\Order\CheckoutException;
use App\Services\Pos\PosService;
use App\Services\Sales\Cheques;
use App\Services\Sales\StoreSales;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** v1.37.0: New sale-এ বিক্রির ধরন (Cash/Credit/Cheque/Card/Bank/Mixed), চেক পেন্ডিং → Cleared/Bounced, কাস্টমার গ্রুপের দাম */
class SaleTypeAndGroupPriceTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $shop;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['store_sales' => true, 'pos' => true, 'accounting' => true]);
        $this->shop = app(StockService::class)->defaultWarehouse();
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
    }

    private function sell(array $over): Order
    {
        $p = $over['product'] ?? Product::factory()->create(['price' => 1000, 'stock' => 10, 'cost_price' => 600]);
        unset($over['product']);

        return app(StoreSales::class)->create($over + [
            'phone' => '01811000222', 'name' => 'Rahim', 'warehouse_id' => $this->shop->id,
            'items' => [['product_id' => $p->id, 'qty' => 2]], 'sale_type' => 'cash', 'payments' => [],
        ], $this->mgr)->fresh();
    }

    public function test_cash_card_bank_and_credit_sales(): void
    {
        $o = $this->sell(['sale_type' => 'cash']);
        $this->assertSame(['cash', 'paid'], [$o->sale_type, $o->payment_status]);
        $this->assertSame('cash', $o->orderPayments()->value('method'));

        $o = $this->sell(['sale_type' => 'card', 'reference' => 'VISA-1']);
        $this->assertSame(['card', 'paid', 'VISA-1'], [$o->sale_type, $o->payment_status, $o->orderPayments()->value('reference')]);

        $o = $this->sell(['sale_type' => 'bank']);
        $this->assertSame('bank', $o->orderPayments()->value('method'));

        $o = $this->sell(['sale_type' => 'credit']);
        $this->assertSame(['credit', 'unpaid'], [$o->sale_type, $o->payment_status]);
        $this->assertEquals(2000, $o->posDue());

        $o = $this->sell(['sale_type' => 'mixed', 'payments' => [['method' => 'cash', 'amount' => 500], ['method' => 'bkash', 'amount' => 1500]]]);
        $this->assertSame(['mixed', 'paid'], [$o->sale_type, $o->payment_status]);

        // walk-in-এ বাকি নয়
        $this->expectException(CheckoutException::class);
        app(PosService::class)->sell(['source' => Order::SOURCE_STORE, 'warehouse_id' => $this->shop->id, 'branch_id' => null, 'label' => 'x'],
            ['items' => [['product_id' => Product::factory()->create(['price' => 100, 'stock' => 5])->id, 'qty' => 1]], 'sale_type' => 'credit', 'payments' => []], $this->mgr);
    }

    public function test_cheque_stays_due_until_cleared_or_bounced(): void
    {
        $o = $this->sell(['sale_type' => 'cheque', 'cheque' => ['cheque_no' => '123456', 'bank_name' => 'City Bank', 'cheque_date' => now()->addDays(3)->toDateString()]]);
        $this->assertSame(['cheque', 'unpaid'], [$o->sale_type, $o->payment_status]);
        $ch = Cheque::where('order_id', $o->id)->firstOrFail();
        $this->assertSame(['pending', 2000.0], [$ch->status, (float) $ch->amount]);
        $this->assertEquals(2000, $o->posDue());

        app(Cheques::class)->clear($ch, $this->mgr);
        $this->assertSame('paid', $o->fresh()->payment_status);
        $this->assertSame('cheque', $o->orderPayments()->value('method'));
        $this->assertSame('cleared', $ch->fresh()->status);

        $o2 = $this->sell(['sale_type' => 'cheque', 'cheque' => ['cheque_no' => '777', 'bank_name' => 'DBBL', 'cheque_date' => now()->toDateString()]]);
        app(Cheques::class)->bounce(Cheque::where('order_id', $o2->id)->first(), $this->mgr, 'Insufficient funds');
        $this->assertSame('unpaid', $o2->fresh()->payment_status);
        $this->assertEquals(2000, $o2->fresh()->posDue());

        // চেকের তথ্য ছাড়া নয়
        $this->expectException(CheckoutException::class);
        $this->sell(['sale_type' => 'cheque', 'cheque' => ['cheque_no' => '', 'bank_name' => 'X', 'cheque_date' => now()->toDateString()]]);
    }

    public function test_group_price_order_fixed_then_rule_then_retail(): void
    {
        $p = Product::factory()->create(['price' => 1000, 'wholesale_price' => 800, 'stock' => 50]);
        $q = Product::factory()->create(['price' => 500, 'stock' => 50]);
        $wh = CustomerGroup::create(['name' => 'Wholesale', 'price_basis' => 'wholesale']);
        $vip = CustomerGroup::create(['name' => 'VIP', 'price_basis' => 'discount', 'discount_percent' => 10]);
        ProductGroupPrice::create(['product_id' => $p->id, 'customer_group_id' => $vip->id, 'price' => 850]);

        $price = fn (Product $x, ?int $group, string $phone = '01911000111') => app(StoreSales::class)
            ->quote($this->shop->id, [['product_id' => $x->id, 'qty' => 1]], 0, $phone, $this->mgr, $group)['lines'][0]['unit_price'];

        $this->assertEquals(1000, $price($p, null));       // সাধারণ
        $this->assertEquals(800, $price($p, $wh->id));      // গ্রুপের নিয়ম: wholesale
        $this->assertEquals(500, $price($q, $wh->id));      // wholesale দাম নেই → সাধারণ
        $this->assertEquals(850, $price($p, $vip->id));     // নির্দিষ্ট দাম আগে
        $this->assertEquals(450, $price($q, $vip->id));     // 10% কম

        // নতুন কাস্টমার: ফর্মে বাছাই করা গ্রুপ সেভ হয়, পরের বার ফোন থেকেই দাম
        $o = $this->sell(['phone' => '01911000111', 'customer_group_id' => $vip->id, 'product' => $q]);
        $this->assertEquals(900, $o->total);
        $this->assertSame($vip->id, Customer::where('phone', '01911000111')->value('customer_group_id'));
        $this->assertEquals(450, $price($q, null));

        // ব্রাউজার থেকে দাম পাঠালেও সার্ভারের দাম
        $o = $this->sell(['phone' => '01911000111', 'product' => $q, 'items' => [['product_id' => $q->id, 'qty' => 1, 'unit_price' => 1]]]);
        $this->assertEquals(450, $o->total);
    }
}
