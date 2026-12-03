<?php

namespace Tests\Feature;

use App\Filament\Pages\StockLevels;
use App\Filament\Resources\ProductBatchResource;
use App\Filament\Resources\StockCountResource;
use App\Filament\Resources\StockCountResource\Pages\CountSheet;
use App\Filament\Resources\StockMovementResource;
use App\Filament\Resources\StockTransferResource;
use App\Filament\Resources\WarehouseResource;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Inventory\PurchaseService;
use App\Services\Inventory\ReorderService;
use App\Services\Inventory\StockService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Support\Barcode128;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** ফেজ ১১ — Inventory */
class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private StockService $s;
    private Warehouse $main;
    private Warehouse $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
        $this->s = app(StockService::class);
        $this->main = $this->s->defaultWarehouse();
        $this->shop = Warehouse::create(['name' => 'Dhanmondi shop', 'code' => 'SHOP1']);
    }

    private function placeOrder(Product $p, int $qty = 1): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);

        return app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => '0171'.random_int(1000000, 9999999), 'address' => 'Mirpur 10, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => $qty]],
        ], Order::SOURCE_WEBSITE);
    }

    public function test_product_edits_are_mirrored_in_warehouse_and_ledger(): void
    {
        $this->assertTrue($this->main->is_default);
        $p = Product::factory()->create(['stock' => 10]);
        $this->assertSame(10.0, $this->s->qtyIn($this->main->id, $p->id));
        $this->assertSame('opening', StockMovement::where('product_id', $p->id)->first()->type);

        $p->update(['stock' => 7]); // প্রোডাক্ট ফর্ম থেকে
        $this->assertSame(7.0, $this->s->qtyIn($this->main->id, $p->id));
        $this->assertSame(-3.0, StockMovement::where('product_id', $p->id)->where('type', 'manual')->value('qty'));
    }

    public function test_orders_take_from_default_first_then_other_warehouses_and_cancel_returns_there(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 2]);           // main: 2
        $this->s->move($p->id, null, $this->shop->id, 5, 'adjustment');           // shop: 5 → মোট 7
        $this->assertSame(7, (int) $p->fresh()->stock);

        $o = $this->placeOrder($p, 4);
        $this->assertSame(3, (int) $p->fresh()->stock);
        $this->assertSame(0.0, $this->s->qtyIn($this->main->id, $p->id));
        $this->assertSame(3.0, $this->s->qtyIn($this->shop->id, $p->id));

        app(OrderStatusService::class)->change($o, Order::CANCELLED);
        $this->assertSame(7, (int) $p->fresh()->stock);
        $this->assertSame(2.0, $this->s->qtyIn($this->main->id, $p->id));
        $this->assertSame(5.0, $this->s->qtyIn($this->shop->id, $p->id));
    }

    public function test_transfer_and_stock_count_with_accounting(): void
    {
        $p = Product::factory()->create(['stock' => 10, 'cost_price' => 100]);
        $t = StockTransfer::create(['transfer_no' => 'TR-1', 'from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->shop->id, 'transfer_date' => now(), 'status' => 'draft']);
        $t->items()->create(['product_id' => $p->id, 'qty' => 4]);
        $this->s->completeTransfer($t);
        $this->assertSame([6.0, 4.0, 10], [$this->s->qtyIn($this->main->id, $p->id), $this->s->qtyIn($this->shop->id, $p->id), (int) $p->fresh()->stock]);

        $big = StockTransfer::create(['transfer_no' => 'TR-2', 'from_warehouse_id' => $this->shop->id, 'to_warehouse_id' => $this->main->id, 'transfer_date' => now(), 'status' => 'draft']);
        $big->items()->create(['product_id' => $p->id, 'qty' => 99]);
        try {
            $this->s->completeTransfer($big);
            $this->fail('not enough stock');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('only 4', $e->getMessage());
        }

        app(ChartOfAccounts::class)->ensure();
        $c = StockCount::create(['count_no' => 'SC-1', 'warehouse_id' => $this->main->id, 'count_date' => now(), 'status' => 'draft']);
        $this->s->loadCountItems($c);
        $c->items()->where('product_id', $p->id)->update(['counted_qty' => 4]); // ২টা কম পাওয়া গেল
        $this->s->completeCount($c);
        $this->assertSame(4.0, $this->s->qtyIn($this->main->id, $p->id));
        $this->assertSame(8, (int) $p->fresh()->stock);
        $coa = app(ChartOfAccounts::class);
        $this->assertSame(200.0, app(Ledger::class)->balance($coa->get('inventory_adjustment'))); // ২ × ১০০ ক্ষতি
    }

    public function test_purchase_weighted_average_cost_batches_and_fefo(): void
    {
        $p = Product::factory()->create(['stock' => 10, 'cost_price' => 100, 'track_batches' => true, 'price' => 300, 'sale_price' => null]);
        $sup = Supplier::create(['name' => 'Beauty Import']);
        $po = Purchase::create(['purchase_no' => 'PO-1', 'supplier_id' => $sup->id, 'warehouse_id' => $this->shop->id, 'purchase_date' => now(), 'status' => Purchase::DRAFT, 'other_cost' => 100]);
        $po->items()->create(['product_id' => $p->id, 'description' => 'Cream', 'qty' => 10, 'unit_cost' => 190, 'line_total' => 1900, 'batch_no' => 'B-LATE', 'expiry_date' => now()->addYear()]);
        $po->items()->create(['product_id' => $p->id, 'description' => 'Cream', 'qty' => 5, 'unit_cost' => 180, 'line_total' => 900, 'batch_no' => 'B-SOON', 'expiry_date' => now()->addDays(10)]);
        app(PurchaseService::class)->recalc($po);
        app(PurchaseService::class)->receive($po->fresh());

        $p->refresh();
        $this->assertSame(25, (int) $p->stock);
        $this->assertSame(15.0, $this->s->qtyIn($this->shop->id, $p->id));
        // ১০×১০০, তারপর ১০×১৯৬.৪৩ (অন্য খরচ ভাগ করে) → ১৪৮.২১, তারপর ৫×১৮৫.৭১ → ১৫৫.৮৯ (আনুমানিক)
        $this->assertEqualsWithDelta(155.9, (float) $p->cost_price, 0.2);
        $this->assertSame(2, ProductBatch::where('product_id', $p->id)->count());

        // মেইন গুদাম খালি করে শপ থেকে বিক্রি → আগে-মেয়াদ-শেষ ব্যাচ আগে
        $this->s->adjust($p->id, null, $this->main->id, -10);
        $this->placeOrder($p, 3);
        $this->assertSame(2, (int) ProductBatch::where('batch_no', 'B-SOON')->value('qty_left'));
        $this->assertSame(10, (int) ProductBatch::where('batch_no', 'B-LATE')->value('qty_left'));
    }

    public function test_reorder_po_labels_and_admin_pages(): void
    {
        $low = Product::factory()->create(['stock' => 1, 'cost_price' => 50, 'reorder_level' => 6, 'sku' => 'SKU-LOW']);
        $sup = Supplier::create(['name' => 'Tangail']);
        $po = ReorderService::draftPurchase(collect([$low]), $sup->id);
        $this->assertSame(Purchase::DRAFT, $po->status);
        $this->assertSame(11, (int) $po->items()->first()->qty); // ৬×২ − ১
        $this->assertSame(550.0, (float) $po->total);
        $this->assertTrue(StockLevels::lowQuery()->whereKey($low->id)->exists());

        $this->assertSame([104, 33, 34, 35, 1, 106], Barcode128::codes('ABC'));
        $this->get(route('admin.labels', ['items' => $low->id.':2']))->assertOk()->assertSee('SKU-LOW')->assertSee('<svg', false);

        foreach ([WarehouseResource::getUrl(), StockMovementResource::getUrl(), StockTransferResource::getUrl(), StockTransferResource::getUrl('create'),
            StockCountResource::getUrl(), ProductBatchResource::getUrl(), StockLevels::getUrl()] as $url) {
            $this->get($url)->assertOk();
        }
        $c = StockCount::create(['count_no' => 'SC-9', 'warehouse_id' => $this->main->id, 'count_date' => now(), 'status' => 'draft']);
        $this->s->loadCountItems($c);
        $item = $c->items()->first();
        Livewire::test(CountSheet::class, ['record' => $c->id])->set('counted.'.$item->id, '0')->assertHasNoErrors();
        $this->assertSame(0, (int) $item->fresh()->counted_qty);
    }
}
