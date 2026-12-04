<?php

namespace Tests\Feature;

use App\Filament\Pages\Pos\PointOfSale;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Support\Modules;
use App\Support\ProductSearch;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** পণ্য খোঁজা: বড়-ছোট অক্ষর, শব্দের ক্রম, SKU (মালিকের অনুরোধ 2026-12-04) */
class ProductSearchTest extends TestCase
{
    use RefreshDatabase;

    private function names(string $term): array
    {
        return ProductSearch::apply(Product::query(), $term)->get()->map(fn ($p) => $p->getTranslation('name', 'en'))->sort()->values()->all();
    }

    public function test_any_case_any_word_order_extra_spaces_and_sku(): void
    {
        Product::factory()->create(['name' => ['en' => 'Atop Rice', 'bn' => 'আতপ চাল'], 'sku' => 'GR-0001']);
        Product::factory()->create(['name' => ['en' => 'Miniket Rice', 'bn' => 'মিনিকেট চাল'], 'sku' => 'GR-0002']);
        Product::factory()->create(['name' => ['en' => 'Beauty Soap', 'bn' => 'সাবান'], 'sku' => 'GR-0003', 'barcode' => '8941100500012']);

        foreach (['rice', 'RICE', 'Rice', 'rIcE', '  rice  '] as $t) {
            $this->assertSame(['Atop Rice', 'Miniket Rice'], $this->names($t), $t);
        }
        $this->assertSame(['Atop Rice'], $this->names('rice atop'));
        $this->assertSame(['Atop Rice'], $this->names('ATOP    rice'));
        $this->assertSame(['Miniket Rice'], $this->names('gr-0002'));
        $this->assertSame(['Beauty Soap'], $this->names('8941100500012'));
        $this->assertSame(['Atop Rice'], $this->names('আতপ'));
        $this->assertSame([], $this->names('rice soap'));
        $this->assertSame([], $this->names('100%'));

        // SQL-এ সত্যিই LOWER দিয়ে তুলনা হয় (লাইভের MariaDB-তে নামের কলাম binary)
        $sql = ProductSearch::apply(Product::query(), 'Rice')->toSql();
        $this->assertStringContainsString("LOWER(JSON_UNQUOTE(JSON_EXTRACT(products.name, '$.en')))", $sql);
        $this->assertSame(['%rice%', '%rice%', '%rice%', '%rice%'], ProductSearch::apply(Product::query(), 'Rice')->getBindings());

        // ওয়েবসাইটের সার্চও একই নিয়মে
        $this->getJson('/api/products?q=RICE+atop')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_pos_search_and_sku_on_tiles(): void
    {
        $this->seed(RolesSeeder::class);
        Modules::save(['pos' => true]);
        $counter = PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
        Product::factory()->create(['name' => ['en' => 'Atop Rice', 'bn' => 'আতপ চাল'], 'sku' => 'GR-0001', 'stock' => 5]);
        Product::factory()->create(['name' => ['en' => 'Beauty Soap', 'bn' => 'সাবান'], 'sku' => 'GR-0003', 'stock' => 5]);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_CASHIER);
        $this->actingAs($u);
        app(PosService::class)->openSession($counter, $u, 0);

        Livewire::test(PointOfSale::class)
            ->assertSee('SKU: GR-0001')->assertSee('SKU: GR-0003')
            ->set('search', 'RICE atop')->assertSee('Atop Rice')->assertDontSee('Beauty Soap');
    }
}
