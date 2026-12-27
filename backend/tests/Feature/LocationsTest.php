<?php

namespace Tests\Feature;

use App\Filament\Pages\FindProduct;
use App\Filament\Pages\StockLevels;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\StockCountResource;
use App\Filament\Resources\StockCountResource\Pages\CountSheet;
use App\Filament\Resources\StockLocationResource;
use App\Filament\Resources\StockLocationResource\Pages\ListStockLocations;
use App\Filament\Support\StockItemSelect;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\Inventory\Locations;
use App\Services\Inventory\StockService;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** রুম-র‍্যাক-তাক (মডিউল locations, plan.md §১৪.ঠ-৪) */
class LocationsTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;
    private int $wh;
    private Locations $loc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['inventory' => true, 'locations' => true]);
        $this->mgr = $this->user(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
        $this->wh = app(StockService::class)->defaultWarehouse()->id;
        $this->loc = app(Locations::class);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    private function shelf(string $code): StockLocation
    {
        return StockLocation::where('code', $code)->firstOrFail();
    }

    public function test_shelves_are_made_in_bulk_and_products_move_between_them(): void
    {
        Livewire::test(ListStockLocations::class)->assertOk()
            ->callAction('addShelves', ['warehouse_id' => $this->wh, 'room' => '1', 'racks' => 'A-B', 'shelves' => 3])->assertHasNoActionErrors();
        $this->assertSame(['R1-A-01', 'R1-A-02', 'R1-A-03', 'R1-B-01', 'R1-B-02', 'R1-B-03'], StockLocation::orderBy('sort')->pluck('code')->all());
        $this->assertSame('Room 1 · Rack A · Shelf 3', $this->shelf('R1-A-03')->place());
        $this->assertSame(0, $this->loc->generate($this->wh, '1', 'A', 3)); // আবার বানালে ডুপ্লিকেট নয়

        $p = Product::factory()->create(['name' => 'Napa 500', 'sku' => 'NAPA', 'stock' => 10]);
        $this->loc->place($this->shelf('R1-A-01'), $p->id, null);
        $this->loc->place($this->shelf('R1-B-02'), $p->id, null, false); // বাড়তি জায়গা
        $this->assertSame('R1-A-01, R1-B-02', Locations::text(Locations::pick($this->loc->forProducts([$p->id]), $p->id)));

        $this->assertSame(1, $this->loc->moveAll($this->shelf('R1-A-01'), $this->shelf('R1-B-03')));
        $this->assertSame('R1-B-03, R1-B-02', Locations::text(Locations::pick($this->loc->forProducts([$p->id]), $p->id)));
        $this->assertEquals(10, $p->fresh()->stock); // স্টকে হাত পড়ে না

        $this->expectException(RuntimeException::class);
        $this->loc->generate($this->wh, null, 'A-Z', 50);
    }

    public function test_find_product_shows_the_shelf_and_scanning_places_products(): void
    {
        $this->loc->generate($this->wh, '2', 'C', 2);
        $s = $this->shelf('R2-C-01');
        $p = Product::factory()->create(['name' => 'Seclo 20', 'sku' => 'SEC20', 'barcode' => '8941234', 'stock' => 7]);

        // তাকের স্টিকার স্ক্যান → তাক খোলে → পণ্য স্ক্যান → তাকে বসে
        $t = Livewire::test(FindProduct::class)->set('q', 'LOC-'.$s->id)->call('search')->assertSet('shelf', $s->id)->assertSee('Nothing is kept here yet')
            ->set('add', '8941234')->call('placeProduct')->assertSee('Seclo 20')
            ->set('add', 'nothing-like-this')->call('placeProduct')->assertNotified();
        $this->assertSame(1, $s->items()->count());

        // নাম দিয়ে খুঁজলে জায়গা দেখায়
        Livewire::test(FindProduct::class)->set('q', 'seclo')->call('search')->assertSee('R2-C-01')->assertSee('Room 2 · Rack C · Shelf 1');
        $t->call('removeProduct', $s->items()->value('id'))->assertSee('Nothing is kept here yet');

        // ক্যাশিয়ার খুঁজতে পারে, বদলাতে বা তাক বানাতে পারে না
        $this->actingAs($this->user(User::ROLE_CASHIER), 'web');
        $this->get(FindProduct::getUrl())->assertOk();
        $this->get(StockLocationResource::getUrl())->assertForbidden();
        Livewire::test(FindProduct::class, ['shelf' => $s->id])->set('shelf', $s->id)->set('add', '8941234')->call('placeProduct')->assertForbidden();
    }

    public function test_shelf_is_shown_where_people_pick_and_count(): void
    {
        $this->loc->generate($this->wh, null, 'A, B', 2);
        $a = Product::factory()->create(['name' => 'Item one', 'sku' => 'I1', 'stock' => 5]);
        $b = Product::factory()->create(['name' => 'Item two', 'sku' => 'I2', 'stock' => 5]);
        $c = Product::factory()->create(['name' => 'Item three', 'sku' => 'I3', 'stock' => 5]);
        $this->loc->place($this->shelf('B-02'), $a->id, null);
        $this->loc->place($this->shelf('A-01'), $b->id, null);

        // প্যাকিং স্লিপ: তাকের ক্রমে, তাক ছাড়া পণ্য শেষে; ইনভয়েসে তাক নেই
        $o = Order::create(['order_no' => 'LOC-1', 'name' => 'A', 'phone' => '01811000333', 'address' => 'Dhaka', 'customer_id' => Customer::create(['name' => 'A', 'phone' => '01811000333'])->id,
            'subtotal' => 300, 'total' => 300, 'cod_amount' => 300, 'status' => Order::PENDING, 'payment_method' => 'cod', 'source' => 'website', 'warehouse_id' => $this->wh]);
        foreach ([$c, $a, $b] as $p) {
            $o->items()->create(['product_id' => $p->id, 'product_name' => $p->name, 'unit_price' => 100, 'qty' => 1, 'line_total' => 100]);
        }
        $this->get('/admin/invoices?slip=1&ids='.$o->id)->assertOk()->assertSeeInOrder(['Item two', 'Shelf: A-01', 'Item one', 'Shelf: B-02', 'Item three']);
        $this->get('/admin/invoices?ids='.$o->id)->assertOk()->assertDontSee('Shelf:');

        // Stock levels: তাক কলাম, "No shelf set" ফিল্টার, সারি থেকে তাক ঠিক করা
        Livewire::test(StockLevels::class)->set('f.shelf', 'none')->assertCanSeeTableRecords([$c])->assertCanNotSeeTableRecords([$a, $b])
            ->callTableAction('shelf', $c, ['shelves' => [$this->shelf('A-02')->id]])->assertHasNoTableActionErrors();
        $this->assertSame(1, $this->shelf('A-02')->items()->count());
        $this->assertStringContainsString('📍A-01', implode('|', StockItemSelect::search('Item two')));

        // গণনার শিট: তাকের ক্রমে, র‍্যাক ধরে
        $count = StockCount::create(['count_no' => 'C-1', 'warehouse_id' => $this->wh, 'status' => 'draft', 'count_date' => now()->toDateString()]);
        foreach ([$a, $b, $c] as $p) {
            $count->items()->create(['product_id' => $p->id, 'system_qty' => 5]);
        }
        Livewire::test(CountSheet::class, ['record' => $count->id])->assertSeeInOrder(['Item two', 'Item three', 'Item one'])
            ->set('rack', '|B')->assertSee('Item one')->assertDontSee('Item two');

        $this->get(ProductResource::getUrl('view', ['record' => $a]))->assertOk()->assertSee('B-02');
        $this->get(route('admin.shelves.print', ['ids' => $this->shelf('A-01')->id]))->assertOk()->assertSee('A-01');
    }

    public function test_import_places_products_and_module_off_hides_everything(): void
    {
        $p = Product::factory()->create(['name' => 'Ace', 'sku' => 'ACE', 'stock' => 5]);
        $r = $this->loc->import([['SKU', 'Shelf'], ['ACE', 'r1-a-03'], ['NOPE', 'R1-A-03'], ['ACE', '']], $this->wh);
        $this->assertSame([1, 1, 2], [$r['placed'], $r['created'], count($r['errors'])]);
        $this->assertSame('Room 1 · Rack A · Shelf 3', $this->shelf('R1-A-03')->place());

        Modules::save(['locations' => false]);
        $this->get(FindProduct::getUrl())->assertForbidden();
        $this->get(StockLocationResource::getUrl())->assertForbidden();
        $this->assertTrue($this->loc->forProducts([$p->id])->isEmpty());
        $this->get(StockLevels::getUrl())->assertOk()->assertDontSee('R1-A-03');
        $this->assertNotNull(Modules::validate(['inventory' => false, 'locations' => true] + Modules::states()));
    }
}
