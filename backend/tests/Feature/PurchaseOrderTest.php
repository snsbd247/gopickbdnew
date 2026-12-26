<?php

namespace Tests\Feature;

use App\Filament\Pages\ReorderSuggestions;
use App\Filament\Resources\PurchaseOrderResource\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrderResource\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrderResource\Pages\ListPurchaseOrders;
use App\Jobs\SendPurchaseOrderSms;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\PurchaseOrders;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Purchase order + রি-অর্ডার (মডিউল purchase_orders, plan.md §১৪.ট-৬) */
class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private Supplier $sup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['purchase_orders' => true, 'purchases' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->sup = Supplier::create(['name' => 'Karim Traders', 'phone' => '01811000777']);
    }

    private function po(Product $p, float $qty = 10, float $cost = 50): PurchaseOrder
    {
        return app(PurchaseOrders::class)->save(null, ['supplier_id' => $this->sup->id, 'items' => [['product_id' => $p->id, 'variant_id' => null, 'qty' => $qty, 'unit_cost' => $cost]]], $this->mgr);
    }

    private function sold(Product $p, float $qty, string $status = 'confirmed'): void
    {
        $c = Customer::firstOrCreate(['phone' => '01811000001'], ['name' => 'Rina']);
        $o = Order::create(['order_no' => 'PO-T'.uniqid(), 'customer_id' => $c->id, 'name' => 'Rina', 'phone' => $c->phone, 'address' => 'Dhaka', 'source' => 'website', 'status' => $status,
            'subtotal' => 100, 'total' => 100, 'cod_amount' => 100, 'delivery_charge' => 0, 'payment_method' => 'cod']);
        $o->items()->create(['product_id' => $p->id, 'product_name' => 'x', 'unit_price' => 10, 'qty' => $qty, 'line_total' => 100]);
    }

    public function test_create_edit_send_print_and_supplier_link(): void
    {
        Queue::fake();
        $p = Product::factory()->create(['name' => 'Lipstick Red', 'cost_price' => 50, 'stock' => 3]);
        Livewire::actingAs($this->mgr, 'web')->test(CreatePurchaseOrder::class)
            ->fillForm(['supplier_id' => $this->sup->id, 'expected_on' => today()->addDays(5)->toDateString(), 'items' => [['item' => (string) $p->id, 'qty' => 10, 'unit_cost' => 48]]])
            ->call('create')->assertHasNoFormErrors();
        $po = PurchaseOrder::sole();
        $this->assertSame(['SO-00001', 'draft'], [$po->order_no, $po->status]);
        $this->assertEquals(480, $po->total);
        $this->get('/po/'.$po->token)->assertNotFound(); // এখনো পাঠানো হয়নি

        Livewire::test(EditPurchaseOrder::class, ['record' => $po->getKey()])->assertFormSet(fn (array $s) => (float) array_values($s['items'])[0]['unit_cost'] === 48.0)
            ->fillForm(['note' => 'Fresh stock only'])->call('save')->assertHasNoFormErrors();
        Livewire::test(ListPurchaseOrders::class)->assertSee('Karim Traders')->callTableAction('send', $po->getKey(), ['sms' => true])->assertHasNoTableActionErrors();
        $this->assertSame('sent', $po->fresh()->status);
        Queue::assertPushed(SendPurchaseOrderSms::class, fn ($j) => str_contains($j->message, '/po/'.$po->token));

        $this->get(route('admin.purchase-orders.print', $po->id))->assertOk()->assertSee('PURCHASE ORDER')->assertSee('Lipstick Red')->assertSee('Fresh stock only');
        auth()->logout();
        $this->get('/po/'.$po->token)->assertOk()->assertSee('SO-00001')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        Modules::save(['purchase_orders' => false]);
        $this->get('/po/'.$po->token)->assertNotFound();
    }

    public function test_part_receive_makes_purchases_and_updates_stock_once(): void
    {
        $p = Product::factory()->create(['cost_price' => 50, 'stock' => 0]);
        $po = $this->po($p);
        $svc = app(PurchaseOrders::class);
        $item = $po->items->first();

        Livewire::actingAs($this->mgr, 'web')->test(ListPurchaseOrders::class)
            ->callTableAction('receive', $po->getKey(), ['rows' => [['id' => $item->id, 'product_id' => $p->id, 'left' => 10, 'qty' => 4, 'unit_cost' => 55]]])->assertHasNoTableActionErrors();
        $pur = Purchase::sole();
        $this->assertSame([Purchase::RECEIVED, $this->sup->id], [$pur->status, $pur->supplier_id]);
        $this->assertEquals([220, 4, 'partial'], [$pur->total, $p->fresh()->stock, $po->fresh()->status]);
        $this->assertEquals(220, $this->sup->fresh()->due());

        try {
            $svc->receive($po, [['id' => $item->id, 'qty' => 7]], $this->mgr);
            $this->fail('বাকির বেশি নেয়া যায় না');
        } catch (RuntimeException) {
        }
        try {
            $svc->save($po->fresh(), ['supplier_id' => $this->sup->id, 'items' => [['product_id' => $p->id, 'variant_id' => null, 'qty' => 1, 'unit_cost' => 1]]], $this->mgr);
            $this->fail('কিছু আসার পরে বদলানো যায় না');
        } catch (RuntimeException) {
        }
        $svc->receive($po, [['id' => $item->id, 'qty' => 6]], $this->mgr);
        $this->assertEquals([10, 'received', 2], [$p->fresh()->stock, $po->fresh()->status, $po->purchases()->count()]);

        $b = $this->po($p);
        $svc->close($b);
        $this->assertSame('cancelled', $b->fresh()->status);
        $c = $this->po($p);
        $svc->receive($c, [['id' => $c->items->first()->id, 'qty' => 1]], $this->mgr);
        $svc->close($c);
        $this->assertSame('received', $c->fresh()->status);
    }

    public function test_reorder_suggestions_and_one_click_drafts(): void
    {
        app(SettingsRepository::class)->set(PurchaseOrders::DAYS, '15');
        $fast = Product::factory()->create(['name' => 'Fast', 'cost_price' => 20, 'stock' => 2, 'reorder_level' => 5]);
        $slow = Product::factory()->create(['name' => 'Slow', 'cost_price' => 30, 'stock' => 1, 'reorder_level' => 4]);
        Product::factory()->create(['name' => 'Plenty', 'stock' => 100, 'reorder_level' => 5]);
        $this->sold($fast, 60);
        $this->sold($fast, 500, Order::CANCELLED); // বাতিল অর্ডার গড়ে নয়
        $old = Purchase::create(['purchase_no' => 'PO-X-1', 'supplier_id' => $this->sup->id, 'purchase_date' => today()->subMonth(), 'status' => Purchase::RECEIVED, 'subtotal' => 0, 'total' => 0]);
        $old->items()->create(['product_id' => $fast->id, 'description' => 'Fast', 'qty' => 1, 'unit_cost' => 20, 'line_total' => 20]);

        $s = app(PurchaseOrders::class)->suggestions();
        $this->assertEqualsCanonicalizing([$fast->id.'-0', $slow->id.'-0'], $s->keys()->all());
        $this->assertEquals([28, $this->sup->id], [$s[$fast->id.'-0']['qty'], $s[$fast->id.'-0']['supplier_id']]); // ৬০/৩০×১৫ − ২
        $this->assertEquals([3, null], [$s[$slow->id.'-0']['qty'], $s[$slow->id.'-0']['supplier_id']]);           // লেভেল পর্যন্ত

        $page = Livewire::actingAs($this->mgr, 'web')->test(ReorderSuggestions::class)->assertSee('Fast')->assertSee('Slow')->assertDontSee('Plenty');
        $page->set('rows.'.$slow->id.'-0.on', true)->call('make');
        $this->assertSame(0, PurchaseOrder::count(), 'সাপ্লায়ার না দিলে নয়');
        $two = Supplier::create(['name' => 'Second', 'phone' => '01811000778']);
        $page->set('rows.'.$slow->id.'-0.supplier_id', $two->id)->call('make')->assertRedirect();
        $this->assertSame(2, PurchaseOrder::count()); // সাপ্লায়ার ধরে আলাদা
        $this->assertEquals(28, PurchaseOrder::where('supplier_id', $this->sup->id)->sole()->items->first()->qty);
        $this->assertTrue(app(PurchaseOrders::class)->suggestions()->isEmpty(), 'আসার পথে — আবার দেখায় না');
    }

    public function test_only_allowed_staff(): void
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($u)->get('/admin/purchase-orders')->assertForbidden();
        $this->actingAs($this->mgr)->get('/admin/purchase-orders')->assertOk();
        $this->actingAs($this->mgr)->get('/admin/reorder-suggestions')->assertOk();
        Modules::save(['purchases' => false]);
        $this->actingAs($this->mgr)->get('/admin/purchase-orders')->assertForbidden();
    }
}
