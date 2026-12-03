<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DemoRecord;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Support\Modules;
use Database\Seeders\GroceryDemoSeeder;
use Database\Seeders\LiveDemoSeeder;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** মুদি দোকানের ডেমো: ক্যাটালগ, ওজনের পণ্য, অনলাইন অর্ডার, POS শিফট — আর demo:purge সব মুছে */
class GroceryDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed([RolesSeeder::class, MessageTemplateSeeder::class]);
        Modules::save(['pos' => true, 'loose' => true, 'storefront' => true]);
        LiveDemoSeeder::$scale = 0.1;
    }

    protected function tearDown(): void
    {
        LiveDemoSeeder::$scale = 1.0;
        parent::tearDown();
    }

    public function test_grocery_demo_builds_shop_with_weighed_items_and_pos_sales_then_purges(): void
    {
        Queue::fake();
        Http::fake();

        $this->seed(GroceryDemoSeeder::class);

        $this->assertSame(37, Category::count()); // ৮ মূল + ২৯ সাব
        $this->assertGreaterThan(150, Product::count());
        $rice = Product::where('sku', 'GR-0001')->first();
        $this->assertTrue($rice->isWeighed());
        $this->assertSame('kg', $rice->unit);
        $this->assertNotEmpty($rice->images()->value('path'));
        Storage::disk('public')->assertExists($rice->images()->value('path'));

        // অনলাইন অর্ডারে দশমিক ওজন
        $this->assertTrue(OrderItem::where('unit', 'kg')->whereRaw('qty <> FLOOR(qty)')->exists());
        // দোকানের বিক্রি: শিফট বন্ধ, অর্ডার পুরনো তারিখে
        $this->assertGreaterThan(0, Order::where('source', Order::SOURCE_POS)->count());
        $this->assertSame(0, PosSession::whereNull('closed_at')->count());
        $this->assertTrue(Order::where('source', Order::SOURCE_POS)->where('created_at', '<', today())->exists());
        $this->assertTrue(Order::where('source', Order::SOURCE_POS)->first()->isDemo());
        Queue::assertNothingPushed();
        Http::assertNothingSent();

        $this->artisan('demo:purge', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, Order::count());
        $this->assertSame(0, Product::count());
        $this->assertSame(0, PosSession::count());
        $this->assertSame(0, PosTerminal::count());
        $this->assertSame(0, DemoRecord::query()->count());
    }

    public function test_reseeding_after_purge_keeps_real_sales_and_reuses_their_products(): void
    {
        $this->seed(GroceryDemoSeeder::class);
        // মালিক ডেমো পণ্যে আসল POS বিক্রি করেছেন (ডেমো হিসেবে চিহ্ন নেই)
        $real = Order::where('source', Order::SOURCE_POS)->first();
        \App\Models\DemoRecord::where('record_type', $real->getMorphClass())->where('record_id', $real->id)->delete();
        $productId = $real->items()->value('product_id');

        $this->artisan('demo:purge', ['--force' => true])->assertSuccessful();
        $this->assertNotNull(Order::find($real->id));
        $this->assertNotNull(Product::find($productId));

        $this->seed(GroceryDemoSeeder::class);
        $this->assertSame(1, Product::where('sku', Product::find($productId)->sku)->count());
        $this->assertGreaterThan(150, Product::count());
    }
}
