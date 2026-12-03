<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\ProductCsv;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Products তালিকা — মালিকের স্যাম্পল (UI.md §৩.ঘ) */
class ProductListPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
    }

    public function test_page_matches_sample_sections_and_cells(): void
    {
        $cat = Category::factory()->create(['name' => ['en' => 'Bed Sheets', 'bn' => 'বিছানার চাদর'], 'tile_color' => '#E3F1EE']);
        $p = Product::factory()->create(['category_id' => $cat->id, 'sku' => 'BS-1045', 'price' => 2800, 'sale_price' => 2200, 'has_variants' => true, 'stock' => 0,
            'name' => ['en' => 'Premium cotton bed sheet', 'bn' => 'প্রিমিয়াম কটন বিছানার চাদর']]);
        foreach (['Single', 'Double', 'King'] as $i => $s) {
            $p->variants()->create(['options' => ['size' => $s], 'stock' => 15, 'sort' => $i]);
        }
        Product::factory()->create(['stock' => 0, 'sku' => 'OUT-1']);
        Product::factory()->create(['stock' => 3, 'sku' => 'LOW-1']);
        Product::factory()->draft()->create();

        Livewire::test(ListProducts::class)
            ->assertSee(['Products', 'Manage your products, stock and pricing', 'Import', 'Export', 'Add Product'])
            ->assertSee(['Total Products', 'Active', 'Low Stock', 'Out of Stock', 'Featured', 'Draft'])
            ->assertSee(['All Categories', 'All Status', 'Stock: All', 'Sort By: Latest', 'Search by product name, SKU...', 'Filter'])
            ->assertSee(['প্রিমিয়াম কটন বিছানার চাদর', 'Variants: ৩ সাইজ', 'BS-1045', 'বিছানার চাদর', '৳ 2,800', '৳ 2,200', '45'])
            ->assertSee(['Out of Stock', 'Low Stock'])
            ->assertViewHas('display', 'list');

        $counts = Livewire::test(ListProducts::class)->instance()->counts();
        $this->assertSame(['total' => 4, 'active' => 3, 'low' => 1, 'out' => 1, 'featured' => 0, 'draft' => 1], $counts);
    }

    public function test_filters_sort_and_cards(): void
    {
        $a = Product::factory()->create(['price' => 500, 'stock' => 50, 'sku' => 'AAA']);
        $low = Product::factory()->create(['price' => 900, 'stock' => 2, 'sku' => 'BBB', 'is_featured' => true]);
        $out = Product::factory()->create(['price' => 700, 'stock' => 0, 'sku' => 'CCC']);
        $draft = Product::factory()->draft()->create(['sku' => 'DDD']);

        Livewire::test(ListProducts::class)->set('stock', 'low')->assertCanSeeTableRecords([$low])->assertCanNotSeeTableRecords([$a, $out]);
        Livewire::test(ListProducts::class)->set('stock', 'out')->assertCanSeeTableRecords([$out])->assertCanNotSeeTableRecords([$a]);
        Livewire::test(ListProducts::class)->set('pstatus', 'draft')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$a]);
        Livewire::test(ListProducts::class)->set('pstatus', 'featured')->assertCanSeeTableRecords([$low])->assertCanNotSeeTableRecords([$a]);
        Livewire::test(ListProducts::class)->set('category', (string) $a->category_id)->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$low]);
        Livewire::test(ListProducts::class)->set('search', 'CCC')->call('applyFilters')->assertCanSeeTableRecords([$out])->assertCanNotSeeTableRecords([$a]);
        Livewire::test(ListProducts::class)->set('sort', 'price_asc')->assertCanSeeTableRecords([$a, $out, $low, $draft], inOrder: true);
        Livewire::test(ListProducts::class)->call('setCard', 'active', 'out')->assertCanSeeTableRecords([$out])->assertCanNotSeeTableRecords([$low]);
        Livewire::test(ListProducts::class)->call('setLayout', 'grid')->assertSet('display', 'grid')->assertCanSeeTableRecords([$a]);
    }

    public function test_duplicate_delete_and_featured_toggle(): void
    {
        $p = Product::factory()->create(['sku' => 'NK-2018', 'stock' => 9, 'name' => ['en' => 'Kantha', 'bn' => 'কাঁথা']]);
        $p->images()->create(['path' => 'products/x.webp', 'sort' => 0]);
        $p->variants()->create(['options' => ['size' => 'L'], 'stock' => 4]);

        Livewire::test(ListProducts::class)->callTableAction('duplicate', $p);
        $copy = Product::where('sku', 'NK-2018-COPY')->firstOrFail();
        $this->assertSame([Product::STATUS_DRAFT, 0.0, 1, 1, 'Kantha (copy)'],
            [$copy->status, $copy->stock, $copy->images()->count(), $copy->variants()->count(), $copy->getTranslation('name', 'en')]);
        $this->assertSame(0.0, $copy->variants()->first()->stock);

        Livewire::test(ListProducts::class)->call('updateTableColumnState', 'is_featured', (string) $p->getKey(), true);
        $this->assertTrue($p->fresh()->is_featured);

        Livewire::test(ListProducts::class)->callTableAction('delete', $p);
        $this->assertSoftDeleted($p);
        Livewire::test(ListProducts::class)->assertCanNotSeeTableRecords([$p])->set('pstatus', 'deleted')->assertCanSeeTableRecords([$p]);
    }

    public function test_csv_import_creates_updates_and_reports_errors_and_export_works(): void
    {
        $cat = Category::factory()->create(['slug' => 'bed-sheets']);
        $existing = Product::factory()->create(['sku' => 'BS-1', 'price' => 1000, 'category_id' => $cat->id]);
        $csv = tempnam(sys_get_temp_dir(), 'pcsv');
        file_put_contents($csv, "\xEF\xBB\xBF".implode("\n", [
            implode(',', ProductCsv::COLUMNS),
            'BS-1,Updated sheet,আপডেট চাদর,bed-sheets,1500,1200,800,7,active,1,,',
            'BS-9,New sheet,নতুন চাদর,bed-sheets,900,,,4,draft,0,Soft,নরম',
            'X-1,Bad,,no-such-cat,100,,,1,active,0,,',
            'X-2,Bad price,,bed-sheets,abc,,,1,active,0,,',
            'X-3,Sale too high,,bed-sheets,100,150,,1,active,0,,',
        ]));

        $r = app(ProductCsv::class)->import($csv);
        $this->assertSame([1, 1, 3], [$r['created'], $r['updated'], count($r['errors'])]);
        $existing->refresh();
        $this->assertSame(['Updated sheet', 'আপডেট চাদর', 1500.0, 1200.0, 7.0, true],
            [$existing->getTranslation('name', 'en'), $existing->getTranslation('name', 'bn'), (float) $existing->price, (float) $existing->sale_price, $existing->stock, $existing->is_featured]);
        $this->assertSame(Product::STATUS_DRAFT, Product::where('sku', 'BS-9')->value('status'));
        $this->assertStringContainsString('no-such-cat', $r['errors'][4]);

        Livewire::test(ListProducts::class)->callAction('exportCsv')->assertFileDownloaded();
        $this->assertSame(ProductResource::bnDigits('2026'), '২০২৬');
    }
}
