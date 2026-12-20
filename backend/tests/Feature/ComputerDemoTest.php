<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DemoRecord;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\WarrantyClaim;
use App\Support\Modules;
use Database\Seeders\ComputerDemoSeeder;
use Database\Seeders\LiveDemoSeeder;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** কম্পিউটার শোরুমের ডেমো: ক্যাটালগ, প্রতিটা পিসের সিরিয়াল = স্টক, POS-এ সিরিয়াল বিক্রি, ক্লেইম — আর demo:purge সব মুছে */
class ComputerDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed([RolesSeeder::class, MessageTemplateSeeder::class]);
        Modules::save(['pos' => true, 'storefront' => true, 'inventory' => true, 'serials' => true]);
        LiveDemoSeeder::$scale = 0.1;
    }

    protected function tearDown(): void
    {
        LiveDemoSeeder::$scale = 1.0;
        parent::tearDown();
    }

    public function test_showroom_demo_has_serials_matching_stock_pos_sales_and_claims_then_purges(): void
    {
        Queue::fake();
        Http::fake();

        $this->seed(ComputerDemoSeeder::class);

        $this->assertSame(33, Category::count()); // ৮ মূল + ২৫ সাব
        $this->assertGreaterThan(100, Product::count());
        $laptop = Product::where('sku', 'PC-0001')->first();
        $this->assertTrue($laptop->track_serial);
        $this->assertSame(24, (int) $laptop->warranty_months);
        Storage::disk('public')->assertExists($laptop->images()->value('path'));
        $this->assertFalse(Product::where('name->en', 'SanDisk 32GB Pen Drive')->value('track_serial'));

        // প্রতিটা সিরিয়ালের পণ্যে দোকানে থাকা পিস = স্টক
        foreach (Product::where('track_serial', true)->get() as $p) {
            $this->assertSame((int) $p->stock, ProductSerial::where('product_id', $p->id)->where('status', ProductSerial::IN_STOCK)->count(), $p->sku);
        }
        // অনলাইনে ডেলিভারি হওয়া পিসে ওয়ারেন্টি চলছে, POS-এ বিক্রি হওয়া পিসও
        $this->assertTrue(ProductSerial::where('status', ProductSerial::SOLD)->whereNotNull('warranty_until')->exists());
        $this->assertTrue(ProductSerial::whereHas('order', fn ($o) => $o->where('source', Order::SOURCE_POS))->exists());
        $this->assertTrue(WarrantyClaim::exists());

        $this->artisan('demo:purge', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, Product::count());
        $this->assertSame(0, ProductSerial::count());
        $this->assertSame(0, WarrantyClaim::count());
        $this->assertSame(0, DemoRecord::count());
    }
}
