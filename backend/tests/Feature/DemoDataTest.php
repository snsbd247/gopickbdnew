<?php

namespace Tests\Feature;

use App\Jobs\SendOrderNotification;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DemoRecord;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\Product;
use App\Services\Courier\CourierManager;
use App\Services\Notification\NotificationService;
use App\Services\Order\OrderStatusService;
use Database\Seeders\LiveDemoSeeder;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed([RolesSeeder::class, MessageTemplateSeeder::class]);
        LiveDemoSeeder::$scale = 0.05;
    }

    protected function tearDown(): void
    {
        LiveDemoSeeder::$scale = 1.0;
        parent::tearDown();
    }

    public function test_demo_seed_creates_full_catalog_orders_and_never_messages_customers(): void
    {
        Queue::fake();
        Http::fake();

        $this->seed(LiveDemoSeeder::class);

        $this->assertSame(58, Category::count()); // ৬ মূল + ৫২ সাব
        $this->assertGreaterThanOrEqual(52, Product::count());
        $this->assertGreaterThan(0, Customer::count());
        $order = Order::where('status', Order::CONFIRMED)->first() ?? Order::first();
        $this->assertTrue($order->isDemo());
        $this->assertGreaterThan(0, $order->items()->count());
        Queue::assertNothingPushed(); // seed থেকে কোনো job (মেসেজ/ফ্রড/CAPI) নয়
        Http::assertNothingSent();

        // ডেমো অর্ডারে স্ট্যাটাস বদলালেও মেসেজ যায় না
        app(NotificationService::class)->notify($order, 'order_confirmed');
        app(NotificationService::class)->send($order, 'order_confirmed');
        Queue::assertNotPushed(SendOrderNotification::class);
        $this->assertSame(0, NotificationLog::count());

        // আসল কুরিয়ারে পাঠানো যায় না
        $order->forceFill(['status' => Order::CONFIRMED])->save();
        $this->expectException(RuntimeException::class);
        app(CourierManager::class)->send($order, 'pathao');
    }

    public function test_seed_refuses_to_run_twice_and_purge_removes_only_demo_data(): void
    {
        $this->seed(LiveDemoSeeder::class);
        $real = Product::factory()->create(['name' => ['en' => 'Real product', 'bn' => 'আসল']]);
        $demoCount = DB()->table('demo_records')->count();
        $this->assertGreaterThan(100, $demoCount);

        try {
            $this->seed(LiveDemoSeeder::class);
            $this->fail('seeded twice');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('demo:purge', $e->getMessage());
        }

        $this->artisan('demo:purge --force')->assertSuccessful();

        $this->assertSame(0, DB()->table('demo_records')->count());
        $this->assertSame(0, Order::withTrashed()->count());
        $this->assertSame(0, Customer::count());
        $this->assertSame([$real->id], Product::withTrashed()->pluck('id')->all());
        $this->assertTrue(Category::whereKey($real->category_id)->exists());
        $this->assertSame([], Storage::disk('public')->allFiles('demo'));
    }
}

function DB(): \Illuminate\Database\DatabaseManager
{
    return app('db');
}
