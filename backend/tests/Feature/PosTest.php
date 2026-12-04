<?php

namespace Tests\Feature;

use App\Filament\Pages\Pos\PointOfSale;
use App\Filament\Pages\Pos\PosReport;
use App\Filament\Resources\PosSessionResource;
use App\Models\Account;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Services\Ledger\PartyLedger;
use App\Services\Order\CheckoutException;
use App\Services\Pos\PosService;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** POS মডিউল (মালিকের অনুরোধ 2026-12-03, plan.md §১৪.খ) */
class PosTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $shop;

    private PosTerminal $counter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['pos' => true]);
        $this->shop = app(StockService::class)->defaultWarehouse();
        $this->counter = PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => $this->shop->id]);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    private function pos(): PosService
    {
        return app(PosService::class);
    }

    public function test_cash_sale_reduces_shop_stock_posts_accounts_and_prints_receipt(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 10, 'sku' => 'NR-500', 'cost_price' => 300]);
        $cashier = $this->user(User::ROLE_CASHIER);
        $s = $this->pos()->openSession($this->counter, $cashier, 1000);

        $o = $this->pos()->checkout($s, [
            'items' => [['product_id' => $p->id, 'qty' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 1000, 'tendered' => 1500]],
        ], $cashier);

        $this->assertSame(Order::SOURCE_POS, $o->source);
        $this->assertSame(Order::DELIVERED, $o->fresh()->status);
        $this->assertSame('paid', $o->payment_status);
        $this->assertEquals(1000, $o->total);
        $this->assertSame(8.0, $p->fresh()->stock);
        $this->assertSame(8.0, app(StockService::class)->qtyIn($this->shop->id, $p->id));
        $this->assertEquals(500, $o->orderPayments->first()->change());
        $this->assertSame(PosService::WALK_IN_PHONE, $o->phone);

        // হিসাব: বিক্রি ১০০০, ক্যাশ ১০০০, Customer receivable ০
        $bal = fn (string $key) => (float) JournalLine::where('account_id', Account::where('system_key', $key)->value('id'))->sum(\DB::raw('debit - credit'));
        $this->assertEquals(1000, $bal('cash'));
        $this->assertEquals(-1000, $bal('sales'));
        $this->assertEquals(0, $bal('customer_receivable'));
        $this->assertEquals(600, $bal('cogs'));

        // শিফট: প্রত্যাশিত = ১০০০ + ১০০০; বন্ধ করলে পার্থক্য
        $this->assertEquals(2000, $this->pos()->summary($s)['expected']);
        $closed = $this->pos()->closeSession($s, 1950);
        $this->assertEquals(-50, $closed->difference);

        $this->actingAs($cashier)->get(route('admin.pos.receipt', $o))->assertOk()->assertSee($o->order_no)->assertSee('500.00');
        $this->actingAs($cashier)->get(route('admin.pos.shift', $s))->assertOk()->assertSee('SHIFT REPORT (Z)');
    }

    public function test_split_and_due_sale_then_due_collection_and_customer_ledger(): void
    {
        $p = Product::factory()->create(['price' => 1200, 'stock' => 5]);
        $mgr = $this->user(User::ROLE_MANAGER);
        $s = $this->pos()->openSession($this->counter, $mgr, 0);
        $sale = fn (array $extra) => $this->pos()->checkout($s, ['items' => [['product_id' => $p->id, 'qty' => 1]]] + $extra, $mgr);

        // বাকিতে বিক্রিতে ফোন লাগবে
        try {
            $sale(['payments' => [['method' => 'cash', 'amount' => 200]]]);
            $this->fail('Due sale without phone should fail');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('phone', $e->getMessage());
        }

        $o = $sale(['phone' => '01811000222', 'name' => 'Karim', 'payments' => [
            ['method' => 'cash', 'amount' => 500], ['method' => 'bkash', 'amount' => 300, 'reference' => 'TRX1'],
        ]]);
        $this->assertSame('partial', $o->payment_status);
        $this->assertEquals(400, $o->posDue());
        $c = Customer::where('phone', '01811000222')->first();
        $this->assertEquals(400, PosService::customerDue($c));

        $ledger = app(PartyLedger::class)->customer($c, now()->startOfYear()->toDateString(), now()->toDateString());
        $this->assertEquals(400, $ledger['closing']);

        $got = $this->pos()->collectDue($c, 1000, 'cash', null, $mgr, $s);
        $this->assertEquals(400, $got);
        $this->assertSame('paid', $o->fresh()->payment_status);
        $ledger = app(PartyLedger::class)->customer($c, now()->startOfYear()->toDateString(), now()->toDateString());
        $this->assertEquals(0, $ledger['closing']);
        $this->assertTrue($ledger['rows']->contains(fn ($r) => str_starts_with($r->text, 'Due collected')));

        $x = $this->pos()->summary($s);
        $this->assertEquals(900, $x['cash_sales']);
        $this->assertEquals(400, $x['due_collected']);
    }

    public function test_rules_discount_limit_shop_stock_and_overpay(): void
    {
        $p = Product::factory()->create(['price' => 1000, 'stock' => 0]);
        $other = Warehouse::create(['name' => 'Godown', 'code' => 'GD']);
        app(StockService::class)->move($p->id, null, $other->id, 5, 'adjustment');
        $q = Product::factory()->create(['price' => 1000, 'stock' => 5]);
        $cashier = $this->user(User::ROLE_CASHIER);
        $s = $this->pos()->openSession($this->counter, $cashier, 0);

        // অন্য গুদামের মাল এই দোকান থেকে বিক্রি নয়
        $this->assertNotEmpty($this->pos()->quote($s, [['product_id' => $p->id, 'qty' => 1]], by: $cashier)['errors']);
        // ক্যাশিয়ারের ছাড় ১০% পর্যন্ত; ম্যানেজারের সীমা নেই
        $this->assertArrayHasKey('discount', $this->pos()->quote($s, [['product_id' => $q->id, 'qty' => 1]], 150, by: $cashier)['errors']);
        $ok = $this->pos()->quote($s, [['product_id' => $q->id, 'qty' => 1]], 100, by: $cashier);
        $this->assertSame([], $ok['errors']);
        $this->assertEquals(900, $ok['total']);
        $this->assertSame([], $this->pos()->quote($s, [['product_id' => $q->id, 'qty' => 1]], 300, by: $this->user(User::ROLE_MANAGER))['errors']);

        $this->expectException(CheckoutException::class);
        $this->pos()->checkout($s, ['items' => [['product_id' => $q->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1500]]], $cashier);
    }

    public function test_pos_screen_flow_and_cashier_only_sees_pos(): void
    {
        Product::factory()->create(['price' => 250, 'stock' => 3, 'sku' => 'SCAN-1', 'name' => ['en' => 'Kantha cushion', 'bn' => 'কাঁথা কুশন']]);
        $cashier = $this->user(User::ROLE_CASHIER);
        $this->actingAs($cashier);

        $this->get('/admin')->assertRedirect(PointOfSale::getUrl());
        $this->get(PosSessionResource::getUrl())->assertForbidden(); // সব শিফটের তালিকা Cashier-এর টিকে নেই
        $this->get(PointOfSale::getUrl())->assertOk()->assertSee('Open your shift');

        Livewire::test(PointOfSale::class)
            ->set('terminalId', $this->counter->id)->set('openingCash', 500)->call('openShift')
            ->assertSee('Kantha cushion')
            ->set('search', 'SCAN-1')->call('scan')
            ->set('search', 'SCAN-1')->call('scan')
            ->assertSee('৳500.00')
            ->call('startPay')->assertSet('paying', true)
            ->set('payments.0.tendered', 1000)
            ->assertSee('Change to give')
            ->call('complete')
            ->assertSet('cart', []);

        $o = Order::where('source', Order::SOURCE_POS)->firstOrFail();
        $this->assertEquals(500, $o->total);
        $this->assertSame($cashier->id, $o->created_by);

        // ম্যানেজার: রিপোর্ট আর শিফট তালিকা; মডিউল বন্ধ হলে POS নেই
        $this->actingAs($this->user(User::ROLE_MANAGER));
        $this->get(PosSessionResource::getUrl())->assertOk()->assertSee('POS shifts');
        Livewire::test(PosReport::class)->assertSee(['Shop sales', '৳500.00', 'Kantha cushion']);
        Modules::save(['pos' => false]);
        $this->get(PointOfSale::getUrl())->assertForbidden();
    }
}
