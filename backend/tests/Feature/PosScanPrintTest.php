<?php

namespace Tests\Feature;

use App\Filament\Pages\Pos\PointOfSale;
use App\Filament\Pages\Pos\PosSettings;
use App\Filament\Resources\ProductResource;
use App\Models\Order;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Livewire\Livewire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** POS: বারকোড স্ক্যান আর থার্মাল রসিদ (plan.md §১৪.ঘ) */
class PosScanPrintTest extends TestCase
{
    use RefreshDatabase;

    private PosTerminal $counter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['pos' => true]);
        $this->counter = PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    private function screen(User $u)
    {
        $this->actingAs($u);
        app(PosService::class)->openSession($this->counter, $u, 0);

        return Livewire::test(PointOfSale::class);
    }

    public function test_lookup_order_barcode_then_sku_then_label_code(): void
    {
        $pos = app(PosService::class);
        $a = Product::factory()->create(['sku' => 'TS-01', 'barcode' => '8941100500012', 'stock' => 5]);
        $b = Product::factory()->create(['sku' => null, 'stock' => 5]);
        $c = Product::factory()->create(['sku' => '8941100500099', 'has_variants' => true, 'stock' => 0]);
        $v = $c->variants()->create(['sku' => 'C-RED', 'barcode' => '8941100500105', 'options' => ['color' => 'Red'], 'stock' => 3]);

        $this->assertSame([$a->id, null], $pos->findByCode('8941100500012'));
        $this->assertSame([$a->id, null], $pos->findByCode('TS-01'));
        $this->assertSame([$c->id, $v->id], $pos->findByCode('8941100500105'));
        $this->assertSame([$c->id, $v->id], $pos->findByCode('C-RED'));
        $this->assertSame([$b->id, null], $pos->findByCode('P'.$b->id));
        $this->assertSame([$c->id, $v->id], $pos->findByCode('P'.$c->id.'-'.$v->id));
        $this->assertNull($pos->findByCode('nope'));

        // লেবেলে যে কোড ছাপা হয়, স্ক্যানে সেটাই মেলে
        $this->actingAs($this->user(User::ROLE_SUPER_ADMIN))
            ->get(route('admin.labels', ['items' => $a->id.':1,'.$b->id.':1,'.$c->id.'-'.$v->id.':1']))
            ->assertOk()->assertSee('8941100500012')->assertSee('P'.$b->id)->assertSee('8941100500105');
    }

    public function test_same_code_five_times_gives_qty_five_and_multiplier(): void
    {
        $p = Product::factory()->create(['price' => 100, 'stock' => 20, 'barcode' => '8941100500012']);
        $q = Product::factory()->create(['price' => 50, 'stock' => 20, 'sku' => 'PEN']);
        $screen = $this->screen($this->user(User::ROLE_CASHIER));

        for ($i = 0; $i < 5; $i++) {
            $screen->call('scan', '8941100500012');
        }
        $screen->assertSet('cart.'.$p->id.'-0.qty', 5)->assertDispatched('pos-scan', ok: true)
            ->call('scan', '3*PEN')->assertSet('cart.'.$q->id.'-0.qty', 3)->assertSet('lastKey', $q->id.'-0')
            ->call('scan', '2 x 8941100500012')->assertSet('cart.'.$p->id.'-0.qty', 7)
            ->assertSee('৳850.00')
            ->call('scan', 'UNKNOWN-1')->assertDispatched('pos-scan', ok: false);

        // শেষ যোগ হওয়া লাইন উপরে
        $this->assertSame($p->id.'-0', array_key_first($screen->get('cart')));
        // স্টকের বেশি হলে সতর্ক
        $screen->call('scan', '30*PEN')->assertNotified('Only 20 in stock at this shop');
    }

    public function test_scanning_a_product_with_options_asks_which_one(): void
    {
        $c = Product::factory()->create(['sku' => 'SAREE', 'has_variants' => true, 'stock' => 0]);
        $c->variants()->create(['sku' => 'SAREE-R', 'options' => ['color' => 'Red'], 'stock' => 3]);
        $this->screen($this->user(User::ROLE_CASHIER))->call('scan', 'SAREE')->assertSet('pickProduct', $c->id)->assertSet('cart', []);
    }

    public function test_sale_auto_prints_thermal_receipt_with_bill_barcode_and_settings(): void
    {
        $p = Product::factory()->create(['price' => 250, 'stock' => 5, 'sku' => 'K-1']);
        $cashier = $this->user(User::ROLE_CASHIER);
        $screen = $this->screen($cashier)->call('scan', 'K-1')->call('startPay')->call('complete');
        $o = Order::where('source', Order::SOURCE_POS)->firstOrFail();
        $screen->assertDispatched('pos-print', url: route('admin.pos.receipt', ['order' => $o->id, 'auto' => 1]));

        // ডিফল্ট ৮০mm: ছাপার জায়গা ৭২mm, বিল নম্বরের বারকোড, ১ কপি
        $html = $this->get(route('admin.pos.receipt', ['order' => $o->id, 'auto' => 1]))->assertOk()
            ->assertSee('size: 80mm auto', false)->assertSee('width: 72mm', false)
            ->assertSee('aria-label="'.$o->order_no.'"', false)->assertDontSee('🖨 Print')->getContent();
        $this->assertSame(1, substr_count($html, '<div class="r">'));

        // সেটিং: ৫৮mm, ২ কপি, অটো-প্রিন্ট বন্ধ
        $this->actingAs($this->user(User::ROLE_SUPER_ADMIN));
        Livewire::test(PosSettings::class)->set('data.paper', '58')->set('data.copies', '2')->set('data.auto_print', false)->call('save');
        $html = $this->get(route('admin.pos.receipt', ['order' => $o->id, 'auto' => 1]))->assertSee('width: 48mm', false)->getContent();
        $this->assertSame(2, substr_count($html, '<div class="r">'));
        $this->assertSame('0', app(SettingsRepository::class)->get(PosService::AUTO_PRINT));

        $this->actingAs($cashier);
        $s2 = Livewire::test(PointOfSale::class)->call('scan', 'K-1')->call('startPay')->call('complete')->assertNotDispatched('pos-print');
        $s2->call('printReceipt')->assertDispatched('pos-print');
    }

    /** মালিক 2026-12-04: POS বিক্রি থার্মাল রসিদ আর A4 ইনভয়েস — দুইভাবেই প্রিন্ট */
    public function test_pos_sale_prints_as_receipt_or_a4_invoice(): void
    {
        Product::factory()->create(['price' => 250, 'stock' => 5, 'sku' => 'K-1']);
        $cashier = $this->user(User::ROLE_CASHIER);
        $screen = $this->screen($cashier)->call('scan', 'K-1')->call('startPay')->call('complete');
        $o = Order::where('source', Order::SOURCE_POS)->firstOrFail();

        // POS স্ক্রিনে দুই বাটন; A4 বাটন ইনভয়েস পাঠায়
        $screen->assertSee('Reprint receipt')->assertSee('A4 invoice')
            ->call('printInvoice')->assertDispatched('pos-print', url: route('admin.pos.invoice', ['order' => $o->id, 'auto' => 1]));

        // A4 ইনভয়েস: ঠিকানা/ডেলিভারি/COD নয়; পেমেন্ট, কাউন্টার, ক্যাশিয়ার
        $this->get(route('admin.pos.invoice', ['order' => $o->id, 'auto' => 1]))->assertOk()
            ->assertSee('INVOICE')->assertSee($o->order_no)->assertSee('Walk-in customer')
            ->assertSee('Counter 1')->assertSee($cashier->name)->assertSee('Paid · Cash')->assertSee('Paid in full')
            ->assertSee('size: A4', false)->assertSee('window.print()', false)
            ->assertDontSee('Deliver to')->assertDontSee('Collect on delivery')->assertDontSee('<td>Delivery</td>', false)
            ->assertDontSee('class="no-print"', false);

        // ট্যাব/মোবাইল (মালিক 2026-12-04: ট্যাবে POS পেজটাই প্রিন্ট হত): POS স্ক্রিন নতুন ট্যাবে খোলে (?popup=1),
        // সেখানে প্রিন্ট শেষে ট্যাব বন্ধ; পপ-আপ আটকালে বাটন
        $screen->assertSee('touch()', false)->assertSee("window.open(this.popupUrl(url), '_blank')", false)->assertSee('pos-printnow', false);
        foreach (['admin.pos.receipt', 'admin.pos.invoice'] as $r) {
            $this->get(route($r, ['order' => $o->id, 'auto' => 1, 'popup' => 1]))->assertOk()
                ->assertSee("addEventListener('afterprint'", false)->assertSee('window.close()', false);
            $this->get(route($r, ['order' => $o->id, 'auto' => 1]))->assertDontSee("addEventListener('afterprint'", false);
        }

        // অন্য ক্যাশিয়ার অন্যের বিক্রি পারবে না; অনলাইন অর্ডার এই পথে নয়
        $this->actingAs($this->user(User::ROLE_CASHIER))->get(route('admin.pos.invoice', $o))->assertForbidden();
        $this->actingAs($this->user(User::ROLE_SUPER_ADMIN))->get(route('admin.pos.invoice', $o))->assertOk();
        $zone = \App\Models\DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $online = app(\App\Services\Order\OrderService::class)->place([
            'name' => 'Karim', 'phone' => '01711111111', 'address' => 'Mirpur 10, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => Product::first()->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE);
        $this->get(route('admin.pos.invoice', $online))->assertNotFound();
        // অনলাইন অর্ডারের সাধারণ ইনভয়েস আগের মতোই
        $this->get(route('admin.invoices', ['ids' => $online->id]))->assertOk()->assertSee('Deliver to')->assertSee('Collect on delivery');

        // সেটিং: বিক্রি শেষে A4 ইনভয়েস
        Livewire::test(PosSettings::class)->set('data.print_type', 'a4')->call('save');
        $this->assertSame('a4', app(SettingsRepository::class)->get(PosService::PRINT_TYPE));
        $this->actingAs($cashier);
        $s2 = Livewire::test(PointOfSale::class)->call('scan', 'K-1')->call('startPay')->call('complete');
        $o2 = Order::where('source', Order::SOURCE_POS)->latest('id')->firstOrFail();
        $s2->assertDispatched('pos-print', url: route('admin.pos.invoice', ['order' => $o2->id, 'auto' => 1]));
    }

    public function test_receipt_scan_opens_order_for_manager_and_barcode_is_unique(): void
    {
        $p = Product::factory()->create(['price' => 250, 'stock' => 5, 'sku' => 'K-1', 'barcode' => '111222333']);
        $mgr = $this->user(User::ROLE_MANAGER);
        $o = app(PosService::class)->checkout(app(PosService::class)->openSession($this->counter, $mgr, 0),
            ['items' => [['product_id' => $p->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 250]]], $mgr);

        $this->actingAs($mgr);
        Livewire::test(PointOfSale::class)->call('scan', $o->order_no)
            ->assertRedirect(\App\Filament\Resources\OrderResource::getUrl('view', ['record' => $o]));

        // একই বারকোড দুটো প্রোডাক্টে নয়
        $other = Product::factory()->create();
        Livewire::test(ProductResource\Pages\EditProduct::class, ['record' => $other->getRouteKey()])
            ->set('data.barcode', '111222333')->call('save')->assertHasErrors(['data.barcode']);
        Livewire::test(ProductResource\Pages\EditProduct::class, ['record' => $other->getRouteKey()])
            ->set('data.barcode', ' 999888777 ')->call('save')->assertHasNoErrors();
        $this->assertSame('999888777', $other->fresh()->barcode);
    }
}
