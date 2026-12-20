<?php

namespace Tests\Feature;

use App\Filament\Pages\Pos\PointOfSale;
use App\Filament\Pages\SerialReport;
use App\Filament\Pages\WarrantyCheck;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Filament\Resources\ProductSerialResource;
use App\Filament\Resources\WarrantyClaimResource;
use App\Jobs\SendWarrantySms;
use App\Models\DeliveryZone;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Purchase;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarrantyClaim;
use App\Services\Courier\CourierManager;
use App\Services\Inventory\PurchaseService;
use App\Services\Inventory\StockService;
use App\Services\Order\CheckoutException;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Pos\PosService;
use App\Services\Serial\Serials;
use App\Services\Serial\Warranty;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** সিরিয়াল নম্বর আর ওয়ারেন্টি (মডিউল serials, v1.33.0 — মালিক 2026-12-20 "সিসি ক্যামেরা ১০০ পিস... তিন ধাপ একসাথে") */
class SerialWarrantyTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private Product $cam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        Modules::save(['serials' => true]);
        $this->cam = Product::factory()->create(['name' => ['en' => 'CC Camera 2MP'], 'price' => 2500, 'sale_price' => null, 'stock' => 0,
            'cost_price' => null, 'track_serial' => true, 'warranty_months' => 12, 'supplier_warranty_months' => 6]);
    }

    private function receive(array $items): Purchase
    {
        $p = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => Supplier::create(['name' => 'Hikvision BD'])->id,
            'purchase_date' => now(), 'status' => Purchase::ORDERED]);
        foreach ($items as $i) {
            $p->items()->create($i + ['product_id' => $this->cam->id, 'description' => 'Camera', 'unit_cost' => 1800, 'line_total' => 1800 * $i['qty']]);
        }
        app(PurchaseService::class)->recalc($p);

        return app(PurchaseService::class)->receive($p, $this->mgr);
    }

    private function order(int $qty = 2): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);
        $o = app(OrderService::class)->place(['name' => 'Rahim', 'phone' => '01722000111', 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $this->cam->id, 'qty' => $qty]]], Order::SOURCE_WEBSITE);

        return app(OrderStatusService::class)->change($o->fresh(), Order::CONFIRMED);
    }

    public function test_purchase_receive_checks_serials_and_can_make_numbers(): void
    {
        foreach (["A1\nA2" => '3 pieces but 2', "A1\nA1\nA2" => 'twice'] as $bad => $msg) {
            try {
                $this->receive([['qty' => 3, 'serials' => $bad]]);
                $this->fail('should refuse');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }
        $this->assertEquals(0, $this->cam->fresh()->stock); // কিছুই ঢোকেনি

        $p = $this->receive([['qty' => 3, 'serials' => "A1\r\nA2\n A3 "]]);
        $this->assertEquals(3, $this->cam->fresh()->stock);
        $s = ProductSerial::where('serial', 'A2')->firstOrFail();
        $this->assertSame([ProductSerial::IN_STOCK, $p->id, 12], [$s->status, $s->purchase_id, $s->warranty_months]);
        $this->assertSame(now()->addMonths(6)->toDateString(), $s->supplier_warranty_until->toDateString());
        $this->assertSame('received', $s->events()->first()->event);

        // আগে থেকে থাকা নম্বর আবার নয়
        $this->expectExceptionMessage('already in the system');
        try {
            $this->receive([['qty' => 1, 'serials' => 'A3']]);
        } finally {
            // বাক্সে সিরিয়াল নেই → দোকানের নিজের নম্বর
            $this->receive([['qty' => 2, 'auto_serial' => true]]);
            $this->assertSame(['SN-00001', 'SN-00002'], ProductSerial::where('generated', true)->orderBy('id')->pluck('serial')->all());
            $this->actingAs($this->mgr)->get(route('admin.serials.print', ['ids' => ProductSerial::where('generated', true)->pluck('id')->implode(',')]))
                ->assertOk()->assertSee('S/N SN-00002')->assertSee('12 months warranty');
        }
    }

    public function test_order_needs_serials_before_courier_and_warranty_starts_on_delivery(): void
    {
        Bus::fake([\App\Jobs\SendOrderNotification::class]);
        $this->receive([['qty' => 4, 'serials' => "A1\nA2\nA3\nA4"]]);
        $o = $this->order(2);

        try {
            app(CourierManager::class)->send($o->fresh(), 'manual', ['tracking_code' => 'X1'], $this->mgr);
            $this->fail('courier needs serials');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('assign serial numbers first', $e->getMessage());
        }

        $item = $o->items()->first();
        Livewire::actingAs($this->mgr, 'web')->test(ViewOrder::class, ['record' => $o->getRouteKey()])
            ->assertSee('Assign serial numbers')
            ->callAction('assignSerials', ['i'.$item->id => "A1\nA9"])->assertNotified('Serial A9 is not in stock for '.$item->product_name.'.');
        Livewire::actingAs($this->mgr, 'web')->test(ViewOrder::class, ['record' => $o->getRouteKey()])
            ->callAction('assignSerials', ['i'.$item->id => "A1\nA2"])->assertNotified('Serial numbers saved');
        $this->assertSame([ProductSerial::SOLD, ProductSerial::SOLD], ProductSerial::whereIn('serial', ['A1', 'A2'])->pluck('status')->all());
        $this->assertNull(Serials::missing($o));

        // একই পিস আরেক অর্ডারে নয়
        $o2 = $this->order(1);
        try {
            app(Serials::class)->assign($o2->items()->first(), ['A1'], $this->mgr);
            $this->fail('A1 is sold');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('is Sold (order '.$o->order_no.')', $e->getMessage());
        }

        app(CourierManager::class)->send($o->fresh(), 'manual', ['tracking_code' => 'X1'], $this->mgr);
        $this->assertNull(ProductSerial::where('serial', 'A1')->value('warranty_until')); // ডেলিভারির আগে শুরু নয়
        app(OrderStatusService::class)->change($o->fresh(), Order::DELIVERED, null, null, 'courier_webhook');
        $a1 = ProductSerial::where('serial', 'A1')->first();
        $this->assertSame(now()->addMonths(12)->toDateString(), $a1->warranty_until->toDateString());
        $this->assertSame($o->customer_id, $a1->customer_id);

        // ইনভয়েসে সিরিয়াল আর ওয়ারেন্টি
        $lines = Serials::invoiceLines($item, $o->fresh());
        $this->assertSame('S/N A1 · Warranty till '.now()->addMonths(12)->format('j M Y'), $lines[0]);
        $this->actingAs($this->mgr)->get(route('admin.invoices', ['ids' => $o->id]))->assertOk()->assertSee('S/N A2');

        // বাতিল হলে পিস আবার স্টকে
        app(Serials::class)->assign($o2->items()->first(), ['A3'], $this->mgr);
        app(OrderStatusService::class)->change($o2->fresh(), Order::CANCELLED);
        $this->assertSame(ProductSerial::IN_STOCK, ProductSerial::where('serial', 'A3')->value('status'));
        $this->assertNull(ProductSerial::where('serial', 'A3')->value('order_id'));

        // ওয়ারেন্টি চেক: সিরিয়াল / ফোন / ইনভয়েস
        foreach (['A1', '01722000111', $o->order_no] as $q) {
            $this->assertNotEmpty(app(Serials::class)->lookup($q)->firstWhere('serial.serial', 'A1'), $q);
        }
        $this->actingAs($this->mgr)->get(WarrantyCheck::getUrl(['q' => 'A1']))->assertOk()->assertSee('CC Camera 2MP')->assertSee('days left');
    }

    public function test_pos_sells_only_scanned_serials(): void
    {
        Modules::save(['serials' => true, 'pos' => true]);
        $wh = app(StockService::class)->defaultWarehouse();
        $this->receive([['qty' => 2, 'serials' => "B1\nB2"]]);
        $counter = PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => $wh->id]);
        $s = app(PosService::class)->openSession($counter, $this->mgr, 0);

        try {
            app(PosService::class)->checkout($s, ['items' => [['product_id' => $this->cam->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 2500]]], $this->mgr);
            $this->fail('needs the serial');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('scan the serial number', $e->getMessage());
        }

        // স্ক্রিনে স্ক্যান: সিরিয়ালের পিস কার্টে; পণ্যের বারকোডে নয়
        $key = $this->cam->id.'-0';
        Livewire::actingAs($this->mgr, 'web')->test(PointOfSale::class)
            ->call('scan', 'B2')->assertSet("cart.$key.serials", ['B2'])->assertSet("cart.$key.qty", 1)
            ->call('scan', 'B2')->assertNotified('Serial B2 is already in the cart')
            ->call('add', $this->cam->id)->assertNotified('This product has serial numbers — scan the serial number on the box.')
            ->call('removeSerial', $key, 'B2')->assertSet('cart', []);

        $order = app(PosService::class)->checkout($s, ['items' => [['product_id' => $this->cam->id, 'qty' => 1, 'serials' => ['B2']]],
            'payments' => [['method' => 'cash', 'amount' => 2500]]], $this->mgr);
        $b2 = ProductSerial::where('serial', 'B2')->first();
        $this->assertSame([ProductSerial::SOLD, $order->id], [$b2->status, $b2->order_id]);
        $this->assertSame(now()->addMonths(12)->toDateString(), $b2->warranty_until->toDateString()); // POS: বিক্রির দিন থেকে
        $this->assertEquals(1, $this->cam->fresh()->stock);
        $this->actingAs($this->mgr)->get(route('admin.pos.receipt', ['order' => $order->id]))->assertOk()->assertSee('S/N B2');
    }

    public function test_claim_replace_repair_charge_and_sms(): void
    {
        Bus::fake([SendWarrantySms::class, \App\Jobs\SendOrderNotification::class]);
        $this->receive([['qty' => 3, 'serials' => "C1\nC2\nC3"]]);
        $o = $this->order(1);
        app(Serials::class)->assign($o->items()->first(), ['C1'], $this->mgr);
        app(OrderStatusService::class)->change($o->fresh(), Order::SHIPPED);
        app(OrderStatusService::class)->change($o->fresh(), Order::DELIVERED);
        $c1 = ProductSerial::where('serial', 'C1')->first();
        $w = app(Warranty::class);

        // ক্লেইম → নতুন পিস দিয়ে বদল (ওয়ারেন্টি পুরনোটার শেষ তারিখ পর্যন্ত)
        Livewire::actingAs($this->mgr, 'web')->test(WarrantyCheck::class, ['q' => 'C1'])
            ->callAction('claim', ['name' => 'Rahim', 'phone' => '01722000111', 'problem' => 'No night vision'], ['serial' => $c1->id])->assertNotified();
        $claim = WarrantyClaim::firstOrFail();
        $this->assertSame([true, ProductSerial::CLAIM], [$claim->in_warranty, $c1->fresh()->status]);
        Bus::assertDispatched(SendWarrantySms::class, fn ($j) => str_contains($j->message, $claim->claim_no) && $j->kind === 'received');

        Livewire::actingAs($this->mgr, 'web')->test(WarrantyClaimResource\Pages\ListWarrantyClaims::class)
            ->callTableAction('replace', $claim, ['serial' => 'C3'])->assertNotified('Replaced — ready for the customer');
        $c3 = ProductSerial::where('serial', 'C3')->first();
        $this->assertSame([ProductSerial::SOLD, $o->id, $c1->warranty_until->toDateString()], [$c3->status, $c3->order_id, $c3->warranty_until->toDateString()]);
        $this->assertSame(ProductSerial::REPLACED, $c1->fresh()->status);
        $this->assertEquals(1, $this->cam->fresh()->stock); // ৩ − বিক্রি ১ − বদল ১
        Bus::assertDispatched(SendWarrantySms::class, fn ($j) => $j->kind === 'ready');
        $w->deliver($claim->fresh(), null, $this->mgr);
        $this->assertSame(WarrantyClaim::DELIVERED, $claim->fresh()->status);

        // নতুন পিসে আবার সমস্যা: ওয়ারেন্টির বাইরে ধরে মেরামত + চার্জ → হিসাবে Other income
        $c3->update(['warranty_until' => now()->subDay()]);
        $claim2 = $w->open($c3->fresh(), null, ['problem' => 'Broken by fall'], $this->mgr);
        $this->assertFalse($claim2->in_warranty);
        $w->toSupplier($claim2, null, $this->mgr);
        $this->assertSame(ProductSerial::AT_SUPPLIER, $c3->fresh()->status);
        $w->backFromSupplier($claim2, $this->mgr);
        $w->resolve($claim2->fresh(), 'repaired', 500, 'New lens', $this->mgr);
        try {
            $w->deliver($claim2->fresh(), null, $this->mgr);
            $this->fail('charge needs a method');
        } catch (RuntimeException) {
        }
        $w->deliver($claim2->fresh(), 'cash', $this->mgr);
        $this->assertSame([ProductSerial::SOLD, true], [$c3->fresh()->status, $claim2->fresh()->charge_paid]);
        $this->assertTrue(JournalEntry::where('source_event', 'warranty.charge')->where('total', 500)->exists());

        $this->actingAs($this->mgr)->get(WarrantyClaimResource::getUrl())->assertOk()->assertSee($claim2->claim_no);
        $this->actingAs($this->mgr)->get(ProductSerialResource::getUrl())->assertOk()->assertSee('C3');
        $this->actingAs($this->mgr)->get(SerialReport::getUrl())->assertOk()->assertSee('CC Camera 2MP');
    }

    public function test_public_check_shows_dates_not_customer(): void
    {
        $this->receive([['qty' => 1, 'serials' => 'D1001']]);
        $this->getJson('/api/warranty?code=D1001')->assertStatus(422); // স্টকে থাকা পিস দেখায় না
        $o = $this->order(1);
        app(Serials::class)->assign($o->items()->first(), ['D1001'], $this->mgr);
        $this->getJson('/api/warranty?code=D1001')->assertOk()->assertJsonPath('data.state', 'not_started');
        app(OrderStatusService::class)->change($o->fresh(), Order::SHIPPED);
        app(OrderStatusService::class)->change($o->fresh(), Order::DELIVERED);
        $r = $this->getJson('/api/warranty?code=D1001')->assertOk()->assertJsonPath('data.state', 'active')
            ->assertJsonPath('data.warranty_until', now()->addMonths(12)->toDateString());
        $this->assertStringNotContainsString('01722000111', $r->getContent());
        $this->assertStringNotContainsString('Rahim', $r->getContent());
        $this->assertTrue($this->getJson('/api/bootstrap')->json('warranty_check'));

        Modules::save(['serials' => false]);
        $this->getJson('/api/warranty?code=D1001')->assertNotFound();
        $this->assertContains('warranty_claims', \App\Sync\Tables::ONLINE_ONLY);
    }

    public function test_transfer_moves_serials_and_stock_check_finds_missing(): void
    {
        Modules::save(['serials' => true, 'inventory' => true]);
        $this->receive([['qty' => 3, 'serials' => "E1\nE2\nE3"]]);
        $main = app(StockService::class)->defaultWarehouse();
        $shop = Warehouse::create(['name' => 'Shop', 'code' => 'SHP', 'is_active' => true, 'branch_id' => $main->branch_id]);
        $t = StockTransfer::create(['transfer_no' => StockTransfer::nextNumber(), 'from_warehouse_id' => $main->id, 'to_warehouse_id' => $shop->id,
            'transfer_date' => now(), 'status' => 'draft']);
        $t->items()->create(['product_id' => $this->cam->id, 'qty' => 2, 'serials' => 'E1']);
        try {
            app(StockService::class)->completeTransfer($t);
            $this->fail('needs 2 serials');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1 of 2', $e->getMessage());
        }
        $t->items()->update(['serials' => "E1\nE2"]);
        app(StockService::class)->completeTransfer($t->fresh());
        $this->assertSame([$shop->id, $shop->id, $main->id], ProductSerial::orderBy('serial')->pluck('warehouse_id')->all());

        // শেলফে E1 পাওয়া গেল, E2 নেই, X9 অচেনা
        $r = app(Serials::class)->audit($shop->id, ['E1', 'X9']);
        $this->assertSame([1, ['E2'], ['X9']], [$r['ok']->count(), $r['missing']->pluck('serial')->all(), $r['unknown']]);
        app(Serials::class)->setCondition($r['missing']->first(), ProductSerial::LOST, 'Stock check', $this->mgr);
        $this->assertSame(ProductSerial::LOST, ProductSerial::where('serial', 'E2')->value('status'));
        $this->assertEquals(1, app(StockService::class)->qtyIn($shop->id, $this->cam->id));
        $this->assertEquals(2, $this->cam->fresh()->stock);
    }
}
