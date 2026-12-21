<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\ViewProduct;
use App\Filament\Resources\ProductResource\RelationManagers\PurchasesRelationManager;
use App\Filament\Resources\ProductResource\RelationManagers\SalesRelationManager;
use App\Filament\Resources\ProductResource\RelationManagers\SerialsRelationManager;
use App\Models\ProductSerial;
use App\Filament\Resources\ProductResource\RelationManagers\StockMovementsRelationManager;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Product\ProductHistory;
use App\Services\Inventory\PurchaseService;
use App\Services\Sales\StoreSales;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** প্রোডাক্টের ডিটেইলস পেজ (v1.35.0): সারাংশ + Sales history, Purchase history, Stock movement */
class ProductDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_details_page_shows_sales_purchases_and_stock_movement(): void
    {
        $this->seed(RolesSeeder::class);
        Modules::save(['store_sales' => true, 'pos' => true]);
        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin);

        $p = Product::factory()->create(['name' => ['en' => 'Cotton Saree'], 'price' => 1000, 'stock' => 5, 'cost_price' => 600]);
        $other = Product::factory()->create(['price' => 300, 'stock' => 5]);

        // কেনা: ১০টা × ৬০০
        $sup = Supplier::create(['name' => 'Tangail Weavers']);
        $buy = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $sup->id, 'purchase_date' => now(), 'status' => Purchase::ORDERED]);
        $buy->items()->create(['product_id' => $p->id, 'description' => 'Saree', 'qty' => 10, 'unit_cost' => 600, 'line_total' => 6000]);
        app(PurchaseService::class)->recalc($buy);
        app(PurchaseService::class)->receive($buy);

        // বিক্রি: অনলাইন ২টা (অন্য পণ্যসহ), দোকানে ৩টা, একটা বাতিল অর্ডার (বিক্রি ধরা হয় না)
        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $online = app(OrderService::class)->place(['name' => 'Online Buyer', 'phone' => '01722000111', 'address' => 'House 4, Road 8, Banani',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 2], ['product_id' => $other->id, 'qty' => 1]]], Order::SOURCE_WEBSITE);
        $cancelled = app(OrderService::class)->place(['name' => 'Cancel Me', 'phone' => '01722000222', 'address' => 'House 5, Road 9, Banani',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]]], Order::SOURCE_WEBSITE);
        app(OrderStatusService::class)->change($cancelled, Order::CANCELLED, 'test');
        $sale = app(StoreSales::class)->create(['phone' => '01811000222', 'name' => 'Shop Buyer', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id,
            'items' => [['product_id' => $p->id, 'qty' => 3]], 'payments' => [['method' => 'cash', 'amount' => 3000]]], $admin);

        $x = app(ProductHistory::class)->summary($p->fresh());
        $this->assertSame([5.0, 2.0, 3.0, 5000.0], [$x['sold_qty'], $x['online_qty'], $x['shop_qty'], $x['sold_amount']]);
        $this->assertSame(2, $x['sold_orders']);
        $this->assertSame([10.0, 6000.0, 600.0], [$x['bought_qty'], $x['bought_amount'], $x['avg_cost']]);
        $this->assertSame((float) $p->fresh()->stock, $x['on_hand']);

        // পেজ: সারি ক্লিকে ডিটেইলস, সারাংশ আর তিনটা ট্যাব
        $this->get(ProductResource::getUrl('view', ['record' => $p]))->assertOk()
            ->assertSee('Cotton Saree')->assertSee('In stock')->assertSee('Sales history')->assertSee('Purchase history')->assertSee('Stock movement');

        Livewire::test(SalesRelationManager::class, ['ownerRecord' => $p, 'pageClass' => ViewProduct::class])
            ->assertCanSeeTableRecords($online->items->where('product_id', $p->id)->merge($sale->items))
            ->assertCountTableRecords(3) // বাতিলটাও তালিকায় থাকে (স্ট্যাটাসসহ), অন্য পণ্যের লাইন না
            ->filterTable('channel', 'shop')->assertCountTableRecords(1)
            ->resetTableFilters()->filterTable('status', 'sold')->assertCountTableRecords(2);

        Livewire::test(PurchasesRelationManager::class, ['ownerRecord' => $p, 'pageClass' => ViewProduct::class])
            ->assertCountTableRecords(1)->assertSee('Tangail Weavers')->assertSee($buy->purchase_no);

        $moves = StockMovement::where('product_id', $p->id)->get();
        $this->assertTrue($moves->contains('type', 'purchase'));
        Livewire::test(StockMovementsRelationManager::class, ['ownerRecord' => $p, 'pageClass' => ViewProduct::class])
            ->assertCountTableRecords($moves->count())
            ->filterTable('direction', 'in')->assertCountTableRecords($moves->where('qty', '>', 0)->count());

        // কেনার দাম শুধু Purchases পার্মিশনে: Order staff ট্যাব দেখে না
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($staff);
        $this->assertFalse(PurchasesRelationManager::canViewForRecord($p, ViewProduct::class));
        $this->assertTrue(SalesRelationManager::canViewForRecord($p, ViewProduct::class));
    }

    public function test_serial_tab_shows_pieces_in_stock_by_variant(): void
    {
        $this->seed(RolesSeeder::class);
        Modules::save(['serials' => true]);
        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin);

        $phone = Product::factory()->create(['name' => ['en' => 'Phone X'], 'price' => 20000, 'stock' => 0, 'track_serial' => true, 'has_variants' => true]);
        $black = $phone->variants()->create(['options' => ['color' => 'Black'], 'stock' => 0]);
        $blue = $phone->variants()->create(['options' => ['color' => 'Blue'], 'stock' => 0]);
        $buy = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => Supplier::create(['name' => 'Importer'])->id,
            'purchase_date' => now(), 'status' => Purchase::ORDERED]);
        $buy->items()->create(['product_id' => $phone->id, 'product_variant_id' => $black->id, 'description' => 'Black', 'qty' => 2, 'unit_cost' => 15000, 'line_total' => 30000, 'serials' => "BK1\nBK2"]);
        $buy->items()->create(['product_id' => $phone->id, 'product_variant_id' => $blue->id, 'description' => 'Blue', 'qty' => 1, 'unit_cost' => 15000, 'line_total' => 15000, 'serials' => 'BL1']);
        app(PurchaseService::class)->recalc($buy);
        app(PurchaseService::class)->receive($buy, $admin);
        ProductSerial::where('serial', 'BK2')->update(['status' => ProductSerial::SOLD]);

        $x = app(ProductHistory::class)->summary($phone->fresh());
        $this->assertSame(2, $x['serials_in_stock']);
        $rows = collect($x['stock'])->keyBy('variant');
        $this->assertSame(1, $rows['Color: Black']['serials']);
        $this->assertSame(1, $rows['Color: Blue']['serials']);

        $this->assertTrue(SerialsRelationManager::canViewForRecord($phone, ViewProduct::class));
        $this->assertSame('2', SerialsRelationManager::getBadge($phone, ViewProduct::class));
        $all = ProductSerial::pluck('id', 'serial');

        Livewire::test(SerialsRelationManager::class, ['ownerRecord' => $phone, 'pageClass' => ViewProduct::class])
            ->assertOk()->assertCanSeeTableRecords([$all['BK1'], $all['BL1']])->assertCanNotSeeTableRecords([$all['BK2']])
            ->assertSee('Black')->assertSee('Blue')
            ->filterTable('product_variant_id', $blue->id)->assertCanSeeTableRecords([$all['BL1']])->assertCanNotSeeTableRecords([$all['BK1']])
            ->resetTableFilters()->filterTable('status', [ProductSerial::SOLD])->assertCanSeeTableRecords([$all['BK2']])->assertCanNotSeeTableRecords([$all['BK1']]);

        $this->get(ProductResource::getUrl('view', ['record' => $phone]))->assertOk()->assertSee('Serial numbers')->assertSee('Serials in stock');

        // সিরিয়াল ছাড়া প্রোডাক্টে ট্যাব নেই; মডিউল বন্ধ হলেও নেই
        $plain = Product::factory()->create(['stock' => 3]);
        $this->assertFalse(SerialsRelationManager::canViewForRecord($plain, ViewProduct::class));
        Modules::save(['serials' => false]);
        $this->assertFalse(SerialsRelationManager::canViewForRecord($phone, ViewProduct::class));
    }
}
