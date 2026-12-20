<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductionRunResource;
use App\Filament\Resources\ProductResource;
use App\Models\BomItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Production\Production;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/** Production / BOM (মডিউল production, মালিক 2026-12-20 "৩টা একসাথে") */
class ProductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_make_products_from_recipe_moves_stock_costs_and_books(): void
    {
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $mgr->assignRole(User::ROLE_MANAGER);
        $fabric = Product::factory()->create(['name' => ['en' => 'Cotton fabric'], 'cost_price' => 100, 'stock' => 20, 'price' => 150]);
        $thread = Product::factory()->create(['name' => ['en' => 'Thread'], 'cost_price' => 10, 'stock' => 50, 'price' => 20]);
        $kurti = Product::factory()->create(['name' => ['en' => 'Hand-stitched kurti'], 'cost_price' => null, 'stock' => 0, 'price' => 1500]);
        BomItem::create(['product_id' => $kurti->id, 'material_id' => $fabric->id, 'qty' => 2]);
        BomItem::create(['product_id' => $kurti->id, 'material_id' => $thread->id, 'qty' => 3, 'sort' => 1]);

        // মডিউল বন্ধ
        $this->actingAs($mgr, 'web')->get(ProductionRunResource::getUrl())->assertForbidden();
        $this->actingAs($mgr, 'web')->get(ProductResource::getUrl('edit', ['record' => $kurti]))->assertOk()->assertDontSee('Materials (recipe)');

        Modules::save(['production' => true]);
        $this->actingAs($mgr, 'web')->get(ProductResource::getUrl('edit', ['record' => $kurti]))->assertOk()->assertSee('Materials (recipe)');
        $mats = Production::materialsFor($kurti->id, 5);
        $this->assertEquals([10, 15], array_column($mats, 'qty'));

        // স্টকের বেশি লাগলে আটকায়, কিছুই বদলায় না
        try {
            app(Production::class)->make(['product_id' => $kurti->id, 'qty' => 20, 'materials' => Production::materialsFor($kurti->id, 20)], $mgr);
            $this->fail('Made without enough material');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Not enough "Cotton fabric"', $e->getMessage());
        }
        $this->assertEquals(20, $fabric->fresh()->stock);
        $this->assertSame(0, \App\Models\ProductionRun::count());
        // নিজেকে দিয়ে নিজে নয়
        $this->expectExceptionOnce(fn () => app(Production::class)->make(['product_id' => $kurti->id, 'qty' => 1, 'materials' => [['product_id' => $kurti->id, 'qty' => 1]]], $mgr), 'itself');

        $run = app(Production::class)->make(['product_id' => $kurti->id, 'qty' => 5, 'materials' => $mats, 'labour_cost' => 500, 'other_cost' => 100,
            'paid_from' => 'cash', 'worker' => 'Rina (artisan)'], $mgr);
        $this->assertSame('PR-1001', $run->no);
        $this->assertEquals(1150, $run->material_cost); // 10×100 + 15×10
        $this->assertEquals(1750, $run->total_cost);
        $this->assertEquals(350, $run->unit_cost);
        $this->assertEquals(10, $fabric->fresh()->stock);
        $this->assertEquals(35, $thread->fresh()->stock);
        $this->assertEquals(5, $kurti->fresh()->stock);
        $this->assertEquals(350, $kurti->fresh()->cost_price);
        $this->assertSame(2, StockMovement::where('type', 'production_use')->count());
        $this->assertSame(1, StockMovement::where('type', 'production')->where('product_id', $kurti->id)->count());

        // হিসাব: মজুরি + অন্য খরচ ৬০০ Inventory-তে, ক্যাশ থেকে
        $coa = app(ChartOfAccounts::class);
        $this->assertSame(600.0, app(Ledger::class)->balance($coa->get('inventory')));
        $this->assertSame(-600.0, app(Ledger::class)->balance($coa->get('cash')));

        // দ্বিতীয়বার মজুরি ছাড়া: ৫টা ২৩০ — আগের ৫টা ৩৫০-এর সাথে গড় ২৯০
        app(Production::class)->make(['product_id' => $kurti->id, 'qty' => 5, 'materials' => Production::materialsFor($kurti->id, 5)], $mgr);
        $this->assertEquals(290, $kurti->fresh()->cost_price);

        $this->actingAs($mgr, 'web')->get(ProductionRunResource::getUrl())->assertOk()->assertSee(['Production', 'PR-1001', 'Hand-stitched kurti', 'Rina (artisan)', 'Make products']);
    }

    private function expectExceptionOnce(callable $fn, string $contains): void
    {
        try {
            $fn();
            $this->fail('No error: '.$contains);
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());
        }
    }
}
