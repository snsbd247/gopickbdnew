<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Filament\Resources\SaleResource;
use App\Filament\Resources\SaleResource\Pages\CreateSale;
use App\Filament\Resources\SaleResource\Pages\ListSales;
use App\Models\Account;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Services\Order\CheckoutException;
use App\Services\Order\OrderService;
use App\Services\Pos\PosService;
use App\Services\Sales\StoreSales;
use App\Support\AmountInWords;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** মডিউল store_sales (v1.35.0): Sales পেজ, New sale (ফোন আগে), আলাদা ইনভয়েস নম্বর আর A4 ইনভয়েস */
class StoreSalesTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['store_sales' => true, 'pos' => true]);
        $this->shop = app(StockService::class)->defaultWarehouse();
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    private function sale(array $over = [], ?User $by = null): Order
    {
        $p = Product::factory()->create(['price' => 1500, 'stock' => 10, 'cost_price' => 1000]);

        return app(StoreSales::class)->create($over + [
            'phone' => '01811000222', 'name' => 'Rahim Uddin', 'address' => 'Shop 12, Elephant Road, Dhaka', 'email' => 'rahim@example.com',
            'warehouse_id' => $this->shop->id,
            'items' => [['product_id' => $p->id, 'qty' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 3000]],
        ], $by ?? $this->user(User::ROLE_MANAGER));
    }

    public function test_new_customer_is_created_with_the_invoice_and_has_its_own_number(): void
    {
        $this->assertNull(Customer::where('phone', '01811000222')->first());
        $this->assertSame(['found' => false, 'phone' => '01811000222'], app(StoreSales::class)->lookup('01811-000222'));

        $o = $this->sale();

        $this->assertSame(['INV-00001', Order::SOURCE_STORE, Order::DELIVERED, 'paid'], [$o->order_no, $o->source, $o->fresh()->status, $o->payment_status]);
        $this->assertNull($o->pos_session_id);
        $this->assertSame('Shop 12, Elephant Road, Dhaka', $o->address);
        $c = Customer::where('phone', '01811000222')->firstOrFail();
        $this->assertSame(['Rahim Uddin', 'Shop 12, Elephant Road, Dhaka', 'rahim@example.com'], [$c->name, $c->address, $c->email]);
        $this->assertSame(8.0, app(StockService::class)->qtyIn($this->shop->id, $o->items->first()->product_id));

        // আগে থেকে থাকা কাস্টমার: ফোন দিলে নাম/ঠিকানা/ইমেইল
        $found = app(StoreSales::class)->lookup('+8801811000222');
        $this->assertTrue($found['found']);
        $this->assertSame(['Rahim Uddin', 'Shop 12, Elephant Road, Dhaka', 'rahim@example.com'], [$found['name'], $found['address'], $found['email']]);

        // পরের ইনভয়েস, প্রিফিক্স সেটিং থেকে
        $this->assertSame('INV-00002', $this->sale(['phone' => '01811000333', 'name' => 'Karim'])->order_no);
        app(\App\Services\Settings\SettingsRepository::class)->set(StoreSales::PREFIX, 'TS');
        $this->assertSame('TS-00001', $this->sale(['phone' => '01811000444', 'name' => 'Salam'])->order_no);
    }

    public function test_due_sale_posts_accounts_and_shows_in_due_book(): void
    {
        $o = $this->sale(['payments' => [['method' => 'bkash', 'amount' => 1000, 'reference' => 'TRX1']]]);

        $this->assertSame('partial', $o->payment_status);
        $c = Customer::where('phone', '01811000222')->firstOrFail();
        $this->assertEquals(2000, PosService::customerDue($c));

        $bal = fn (string $key) => (float) JournalLine::where('account_id', Account::where('system_key', $key)->value('id'))->sum(\DB::raw('debit - credit'));
        $this->assertEquals(1000, $bal('bkash'));
        $this->assertEquals(2000, $bal('customer_receivable'));
        $this->assertEquals(-3000, $bal('sales'));

        // বাকি আদায় (POS-এর মতোই)
        $this->assertEquals(2000, app(PosService::class)->collectDue($c, 2000, 'cash', null, $this->user(User::ROLE_MANAGER)));
        $this->assertSame('paid', $o->fresh()->payment_status);
    }

    public function test_rules_phone_and_name_required_stock_and_cashier_discount_limit(): void
    {
        foreach ([['phone' => ''], ['name' => ' '], ['warehouse_id' => 99999]] as $bad) {
            try {
                $this->sale($bad);
                $this->fail('should be rejected: '.json_encode($bad));
            } catch (CheckoutException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        $p = Product::factory()->create(['price' => 100, 'stock' => 1]);
        try {
            app(StoreSales::class)->create(['phone' => '01811000222', 'name' => 'A', 'warehouse_id' => $this->shop->id,
                'items' => [['product_id' => $p->id, 'qty' => 3]], 'payments' => []], $this->user(User::ROLE_MANAGER));
            $this->fail('stock');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('in this shop', $e->getMessage());
        }
        // ক্যাশিয়ারের ছাড়ের সীমা (Sales পার্মিশনের "Any discount" না থাকলে)
        try {
            $this->sale(['discount' => 1000, 'payments' => []], $this->user(User::ROLE_CASHIER));
            $this->fail('discount');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('ask a manager', $e->getMessage());
        }
        $this->assertSame(0, Order::where('source', Order::SOURCE_STORE)->count());
    }

    public function test_orders_page_shows_only_online_orders_and_sales_page_shows_shop_sales(): void
    {
        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $online = app(OrderService::class)->place(['name' => 'Online', 'phone' => '01722000111', 'address' => 'House 4, Road 8, Banani',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => Product::factory()->create(['stock' => 5])->id, 'qty' => 1]]], Order::SOURCE_WEBSITE);
        $sale = $this->sale();
        $cashier = $this->user(User::ROLE_CASHIER);
        $counter = PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => $this->shop->id]);
        $pos = app(PosService::class)->checkout(app(PosService::class)->openSession($counter, $cashier, 0), [
            'items' => [['product_id' => Product::factory()->create(['price' => 200, 'stock' => 5])->id, 'qty' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 200]],
        ], $cashier);

        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin);

        Livewire::test(ListOrders::class)->assertCanSeeTableRecords([$online])->assertCanNotSeeTableRecords([$sale, $pos]);
        Livewire::test(ListSales::class)->assertCanSeeTableRecords([$sale, $pos])->assertCanNotSeeTableRecords([$online]);

        $this->get(SaleResource::getUrl('view', ['record' => $sale]))->assertOk()->assertSee('INV-00001');
        // বাঁ পাশের মেনুতে Sales আর New sale (মডিউল বন্ধ হলে লুকায় — নিচে)
        $this->get(\App\Filament\Pages\Dashboard::getUrl())->assertOk()->assertSee(SaleResource::getUrl('index'))->assertSee(SaleResource::getUrl('create'));
        $this->get(SaleResource::getUrl('view', ['record' => $online]))->assertNotFound();
        app(\App\Services\Settings\SettingsRepository::class)->set('sales.invoice_terms', "Keep the full box for warranty.\nGoods once sold are not refunded.");
        $this->get(route('admin.sales.invoice', $sale))->assertOk()->assertSee('Invoice No')->assertSee('Rahim Uddin')
            ->assertSee('W. Days')->assertSee('1. Keep the full box for warranty.')->assertSee('2. Goods once sold are not refunded.')
            ->assertSee('Shop 12, Elephant Road, Dhaka')->assertSee('Three thousand taka only');
        $this->get(route('admin.sales.invoice', $pos))->assertOk()->assertSee($pos->order_no); // POS-এর বিক্রিও একই A4 ডিজাইনে
        $this->get(route('admin.sales.invoice', $online))->assertNotFound();
        // থার্মাল রসিদ: দোকানের সেলেও (POS রসিদের ডিজাইন, কাউন্টারের বদলে বিক্রেতা); POS-এর A4-ও খোলে
        $this->get(route('admin.sales.receipt', $sale))->assertOk()->assertSee('INV-00001')->assertSee('Sold by')->assertSee('Rahim Uddin');
        $this->get(route('admin.sales.receipt', $online))->assertNotFound();
        $this->assertSame(route('admin.sales.invoice', $pos), SaleResource::printUrl($pos));
        $this->assertSame(route('admin.pos.receipt', $pos), SaleResource::receiptUrl($pos));

        // মডিউল বন্ধ: Orders-এ আগের মতো সব
        Modules::save(['store_sales' => false]);
        Livewire::test(ListOrders::class)->assertCanSeeTableRecords([$online, $sale, $pos]);
        $this->get(SaleResource::getUrl('index'))->assertForbidden();
        $this->get(\App\Filament\Pages\Dashboard::getUrl())->assertOk()->assertDontSee(SaleResource::getUrl('create'));
    }

    public function test_new_sale_form_fills_existing_customer_and_saves(): void
    {
        $this->sale(); // কাস্টমার Rahim তৈরি
        $p = Product::factory()->create(['price' => 250, 'stock' => 10, 'sku' => 'MOUSE-1']);
        $manager = $this->user(User::ROLE_MANAGER);
        $this->actingAs($manager);

        Livewire::test(CreateSale::class)
            ->fillForm(['phone' => '01811000222'])
            ->assertFormSet(['name' => 'Rahim Uddin', 'address' => 'Shop 12, Elephant Road, Dhaka', 'email' => 'rahim@example.com'])
            ->call('enterCode', 'MOUSE-1')
            ->call('enterCode', 'MOUSE-1') // একই পণ্য আবার স্ক্যান = পরিমাণ বাড়ে
            ->assertCount('cart', 1)
            ->call('save')
            ->assertHasNoFormErrors();

        $o = Order::where('source', Order::SOURCE_STORE)->latest('id')->firstOrFail();
        $this->assertSame(['INV-00002', 500.0, 'paid'], [$o->order_no, (float) $o->total, $o->payment_status]); // খালি পরিমাণ = পুরো টাকা নগদে
        $this->assertSame(2.0, (float) $o->items->first()->qty);
        $this->assertSame(1, Customer::where('phone', '01811000222')->count());

        // অনুমতি: Order staff বিক্রি করতে পারে, Shareholder শুধু দেখে
        $this->actingAs($this->user(User::ROLE_SHAREHOLDER));
        $this->get(SaleResource::getUrl('index'))->assertOk();
        $this->get(SaleResource::getUrl('create'))->assertForbidden();
    }

    public function test_new_sale_adds_products_by_scan_or_search(): void
    {
        $this->actingAs($this->user(User::ROLE_MANAGER));
        $mouse = Product::factory()->create(['name' => ['en' => 'Wireless Mouse'], 'price' => 250, 'stock' => 5, 'sku' => 'MSE-9', 'barcode' => '8940000000017']);
        $shirt = Product::factory()->create(['name' => ['en' => 'Polo Shirt'], 'price' => 600, 'stock' => 0, 'has_variants' => true]);
        $xl = $shirt->variants()->create(['options' => ['size' => 'XL'], 'barcode' => '8940000000024', 'stock' => 4]);
        Modules::save(['serials' => true]);
        $laptop = Product::factory()->create(['name' => ['en' => 'Laptop Pro'], 'price' => 50000, 'stock' => 2, 'track_serial' => true]);
        app(\App\Services\Serial\Serials::class)->addExisting($laptop->id, null, $this->shop->id, ['LP-001', 'LP-002']);

        $page = Livewire::test(CreateSale::class);

        // নাম লিখে খোঁজা: দাম আর এই দোকানের স্টক সহ; ভ্যারিয়েন্ট আলাদা লাইনে
        $found = $page->instance()->searchProducts('mouse');
        $this->assertSame([(string) $mouse->id], array_column($found, 'key'));
        $this->assertSame('৳250.00', $found[0]['price']);
        $this->assertSame([$shirt->id.'-'.$xl->id], array_column($page->instance()->searchProducts('polo'), 'key'));

        // বারকোড → সরাসরি কার্টে; ভ্যারিয়েন্টের বারকোড → সেই সাইজ; না মিললে কিছু যোগ হয় না
        $page->call('enterCode', '8940000000017')->call('enterCode', '8940000000024')->call('enterCode', 'NOPE-404');
        $this->assertCount(2, $page->get('cart'));
        // তালিকা থেকে বাছাই (একই পণ্য = পরিমাণ বাড়ে)
        $page->call('addItem', (string) $mouse->id);
        // সিরিয়াল স্ক্যান → ল্যাপটপ + সেই সিরিয়াল; দ্বিতীয় সিরিয়াল একই লাইনে, একই সিরিয়াল দুবার না
        $page->call('enterCode', 'LP-001')->call('enterCode', 'LP-002')->call('enterCode', 'LP-002');
        $this->assertFalse($page->instance()->enterCode('LP-002')['ok']);

        $rows = collect($page->instance()->cartRows())->keyBy('name');
        $this->assertCount(3, $rows);
        $this->assertSame(2.0, $rows['Wireless Mouse']['qty']);
        $this->assertSame('৳500.00', $rows['Wireless Mouse']['total']);
        $this->assertSame(['LP-001', 'LP-002'], $rows['Laptop Pro']['serials']);
        $this->assertSame(2.0, $rows['Laptop Pro']['qty']);

        // পরিমাণ − / + / মুছে ফেলা; স্টকের বেশি হলে সতর্ক
        $mouseRow = $rows['Wireless Mouse']['id'];
        $page->call('setQty', $mouseRow, 9);
        $this->assertStringContainsString('in this shop', collect($page->instance()->cartRows())->firstWhere('id', $mouseRow)['error']);
        $page->call('changeQty', $mouseRow, -8);
        $this->assertSame(1.0, collect($page->instance()->cartRows())->firstWhere('id', $mouseRow)['qty']);
        $page->call('changeQty', $mouseRow, -1); // ০ হলে লাইন বাদ
        $this->assertCount(2, $page->get('cart'));

        $page->fillForm(['phone' => '01911000555', 'name' => 'Nabil'])->call('save')->assertHasNoFormErrors();
        $o = Order::where('source', Order::SOURCE_STORE)->latest('id')->firstOrFail();
        $this->assertSame(50000 * 2 + 600.0, (float) $o->total);
        $this->assertSame(0, \App\Models\ProductSerial::whereIn('serial', ['LP-001', 'LP-002'])->where('status', \App\Models\ProductSerial::IN_STOCK)->count());
    }

    public function test_amount_in_words(): void
    {
        $this->assertSame('One lakh twenty-five thousand three hundred forty taka and fifty paisa only', AmountInWords::taka(125340.5));
        $this->assertSame('Zero taka only', AmountInWords::taka(0));
        $this->assertSame('Two crore taka only', AmountInWords::taka(20000000));
    }
}
