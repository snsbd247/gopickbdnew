<?php

namespace Tests\Feature;

use App\Filament\Pages\ReturnsReport;
use App\Filament\Resources\DamageRecordResource;
use App\Filament\Resources\ReturnRequestResource;
use App\Models\DamageRecord;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Inventory\StockService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Returns\ReturnService;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ফেজ ১২ — Returns & Damage */
class ReturnsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private ChartOfAccounts $coa;
    private Ledger $ledger;
    private ReturnService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->coa = app(ChartOfAccounts::class);
        $this->coa->ensure();
        $this->ledger = app(Ledger::class);
        $this->svc = app(ReturnService::class);
    }

    private function bal(string $k): float
    {
        return $this->ledger->balance($this->coa->get($k));
    }

    private function order(array $products, ?int $userId = null): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);

        return app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => '0171'.random_int(1000000, 9999999), 'address' => 'Mirpur 10, Dhaka', 'delivery_zone_id' => $zone->id,
            'items' => collect($products)->map(fn ($p) => ['product_id' => $p->id, 'qty' => 2])->all(),
        ], Order::SOURCE_WEBSITE, $userId ? ['user_id' => $userId] : []);
    }

    private function to(Order $o, array $statuses): Order
    {
        foreach ($statuses as $s) {
            $o = app(OrderStatusService::class)->change($o, $s);
        }

        return $o;
    }

    public function test_customer_requests_a_return_from_the_account(): void
    {
        Storage::fake('public');
        $customer = User::factory()->create();
        $p = Product::factory()->create(['price' => 500, 'stock' => 10]);
        $o = $this->to($this->order([$p], $customer->id), [Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED]);
        $item = $o->items()->first();

        $info = $this->actingAs($customer)->getJson('/api/me/orders/'.$o->order_no)->assertOk();
        $this->assertTrue($info->json('data.can_return'));
        $this->assertSame(2, $info->json('data.returnable.0.max_qty'));

        $this->actingAs($customer)->post('/api/me/orders/'.$o->order_no.'/returns', [
            'items' => [['order_item_id' => $item->id, 'qty' => 1]], 'reason' => 'damaged', 'note' => 'Torn corner',
            'photos' => [UploadedFile::fake()->image('torn.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $r = ReturnRequest::first();
        $this->assertSame(['requested', 'customer', 1], [$r->status, $r->requested_via, count($r->photos)]);
        Storage::disk('public')->assertExists($r->photos[0]);

        // ফেরতের সীমা পার হলে আর না
        $o->update(['delivered_at' => now()->subDays(30)]);
        $this->actingAs($customer)->postJson('/api/me/orders/'.$o->order_no.'/returns', ['items' => [['order_item_id' => $item->id, 'qty' => 1]], 'reason' => 'other'])
            ->assertStatus(422);
    }

    public function test_partial_return_after_delivery_restock_damage_and_refund_accounting(): void
    {
        $a = Product::factory()->create(['price' => 500, 'stock' => 10, 'cost_price' => 300]);
        $b = Product::factory()->create(['price' => 400, 'stock' => 10, 'cost_price' => 200]);
        $o = $this->to($this->order([$a, $b]), [Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED]);
        $this->assertSame(1800.0, $this->bal('sales'));
        $this->assertSame(1000.0, $this->bal('cogs'));

        [$ia, $ib] = [$o->items->firstWhere('product_id', $a->id), $o->items->firstWhere('product_id', $b->id)];
        $r = $this->svc->create($o, [['order_item_id' => $ia->id, 'qty' => 1], ['order_item_id' => $ib->id, 'qty' => 2]], 'quality', null, [], 'admin', 'customer', $this->admin);
        $this->assertSame('approved', $r->status);
        $wh = app(StockService::class)->defaultWarehouse()->id;
        $items = $r->items->keyBy('product_id');
        $this->svc->receive($r, $wh, [$items[$a->id]->id => 'restock', $items[$b->id]->id => 'damaged'], $this->admin);

        $this->assertSame(9, (int) $a->fresh()->stock);      // ১০ − ২ + ১
        $this->assertSame(8, (int) $b->fresh()->stock);      // নষ্ট — স্টকে ফেরে না
        $this->assertSame(700.0, $this->bal('cogs'));        // ১০০০ − ৩০০ (ভালো মাল ফেরত)
        $this->assertSame(0.0, $this->bal('damage_loss'));   // নষ্টের খরচ আগেই COGS-এ
        $this->assertSame(1, DamageRecord::where('source', 'return')->count());

        $this->svc->complete($r->fresh(), 'bkash', 1300, null, 'TRX99');
        $this->assertSame(1300.0, -$this->bal('sales_returns')); // আয় কমানো (contra-income ডেবিট)
        $this->assertSame(-1300.0, $this->bal('bkash'));
        $this->assertSame('completed', $r->fresh()->status);
        $this->assertSame([], array_filter($this->svc->returnable($o->fresh('items')), fn ($q, $id) => $id === $ib->id, ARRAY_FILTER_USE_BOTH)); // আর ফেরত নয়
    }

    public function test_courier_rto_waits_for_receipt_and_books_damage(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 10, 'cost_price' => 300]);
        $o = $this->to($this->order([$p]), [Order::CONFIRMED, Order::SHIPPED]);
        $this->assertSame(8, (int) $p->fresh()->stock);

        $this->to($o, [Order::RETURNED]);
        $this->assertSame(8, (int) $p->fresh()->stock); // QC-র আগে স্টকে ঢোকে না
        $r = ReturnRequest::where('order_id', $o->id)->first();
        $this->assertSame(['courier_rto', 'approved', 'system'], [$r->type, $r->status, $r->requested_via]);

        // ড্যাশবোর্ডের To Do: কাজ বাকি থাকা অনুরোধ; লিংক Returns পেজের 'open' কার্ডে
        $this->assertSame(1, app(\App\Services\Report\DashboardData::class)->todo()['returns']);
        \Livewire\Livewire::actingAs($this->admin)->test(\App\Filament\Resources\ReturnRequestResource\Pages\ListReturnRequests::class, ['card' => 'open'])
            ->assertCanSeeTableRecords([$r]);
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Return Requests (1)')->assertSee('card=open', false);

        // দুটোর একটা নষ্ট: আলাদা লাইন নেই — পুরো লাইন নষ্ট ধরে পরীক্ষা
        $this->svc->receive($r, app(StockService::class)->defaultWarehouse()->id, [$r->items->first()->id => 'damaged'], $this->admin);
        $this->assertSame(8, (int) $p->fresh()->stock);
        $this->assertSame(600.0, $this->bal('damage_loss')); // বিক্রি হয়নি — মাল Inventory-তে ছিল
        $this->assertSame(-600.0, $this->bal('inventory'));

        $this->svc->complete($r->fresh(), 'none');
        $this->assertSame('completed', $r->fresh()->status);
        $this->assertSame(0, app(\App\Services\Report\DashboardData::class)->todo()['returns']); // শেষ হলে আর গোনা হয় না
    }

    public function test_warehouse_damage_and_settling_it(): void
    {
        $p = Product::factory()->create(['stock' => 10, 'cost_price' => 100]);
        $wh = app(StockService::class)->defaultWarehouse()->id;
        $d = $this->svc->recordDamage($p->id, null, $wh, 3, 'broken', 'Fell from shelf', null, 'to_supplier', $this->admin);
        $this->assertSame(7, (int) $p->fresh()->stock);
        $this->assertSame(300.0, $this->bal('damage_loss'));

        $sup = Supplier::create(['name' => 'Maker']);
        $this->svc->resolveDamage($d, 'returned_to_supplier', 250, $sup->id);
        $this->assertSame(50.0, $this->bal('damage_loss'));
        $this->assertSame(-250.0, $this->bal('supplier_payable')); // সাপ্লায়ারের কাছে দেনা কমল
        $this->assertSame(50.0, $d->fresh()->loss());

        $d2 = $this->svc->recordDamage($p->id, null, $wh, 2, 'stain', null, null, 'repair', $this->admin);
        $this->svc->resolveDamage($d2, 'repaired');
        $this->assertSame(7, (int) $p->fresh()->stock);
        $this->assertSame(50.0, $this->bal('damage_loss'));

        $this->expectException(\RuntimeException::class);
        $this->svc->resolveDamage($d2->fresh(), 'repaired'); // আবার নয়
    }

    public function test_module_off_keeps_old_behaviour_and_admin_pages_open(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 10]);
        $this->actingAs($this->admin);
        $o = $this->to($this->order([$p]), [Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED]);
        $r = $this->svc->create($o, [['order_item_id' => $o->items->first()->id, 'qty' => 1]], 'damaged', 'x', [], 'customer', 'customer');
        $this->svc->receive($r, app(StockService::class)->defaultWarehouse()->id, [], $this->admin);
        foreach ([ReturnRequestResource::getUrl(), ReturnRequestResource::getUrl('create'), ReturnRequestResource::getUrl('view', ['record' => $r]),
            DamageRecordResource::getUrl(), ReturnsReport::getUrl()] as $url) {
            $this->get($url)->assertOk();
        }

        Modules::save(['returns' => false]);
        $this->get(ReturnRequestResource::getUrl())->assertForbidden();
        $p2 = Product::factory()->create(['price' => 500, 'stock' => 10]);
        $o2 = $this->to($this->order([$p2]), [Order::CONFIRMED, Order::SHIPPED, Order::RETURNED]);
        $this->assertSame(10, (int) $p2->fresh()->stock); // আগের মতো সাথে সাথে স্টকে
        $this->assertSame(0, ReturnRequest::where('order_id', $o2->id)->count());
    }
}
