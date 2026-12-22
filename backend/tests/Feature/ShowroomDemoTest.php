<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Purchase;
use App\Models\WarehouseStock;
use Database\Seeders\LiveDemoSeeder;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\ShowroomDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** শোরুমের ইতিহাসের ডেমো (ছোট করে): সব উৎসে বিক্রি, কেনা, সিরিয়াল = স্টক, হিসাব মেলে, বাইরের কোনো কল নয় */
class ShowroomDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed([RolesSeeder::class, MessageTemplateSeeder::class]);
        LiveDemoSeeder::$scale = 0.1;
        ShowroomDemoSeeder::$days = 6;
    }

    protected function tearDown(): void
    {
        LiveDemoSeeder::$scale = 1.0;
        ShowroomDemoSeeder::$days = 730;
        parent::tearDown();
    }

    public function test_showroom_history_fills_every_area_and_books_balance(): void
    {
        \App\Models\User::factory()->create(['type' => \App\Models\User::TYPE_ADMIN])->assignRole(\App\Models\User::ROLE_SUPER_ADMIN);

        $this->seed(ShowroomDemoSeeder::class);

        $this->assertTrue(Purchase::where('status', Purchase::RECEIVED)->exists());
        foreach ([Order::SOURCE_POS, Order::SOURCE_STORE] as $src) {
            $this->assertTrue(Order::where('source', $src)->exists(), $src);
        }
        $this->assertTrue(Order::whereNotIn('source', Order::COUNTER_SOURCES)->exists());
        $this->assertTrue(Order::where('status', Order::DELIVERED)->exists());
        $this->assertGreaterThan(5, Employee::count());
        $this->assertTrue(DB::table('attendances')->exists());
        $this->assertTrue(DB::table('page_views')->exists());

        // প্রতিটা গুদামে: দোকানে থাকা পিস = স্টক + খোলা অনলাইন অর্ডারে আটকানো (সিরিয়াল বসে পাঠানোর সময়)
        foreach (Product::where('track_serial', true)->pluck('id') as $pid) {
            $held = (int) \App\Models\OrderItem::where('product_id', $pid)
                ->whereHas('order', fn ($o) => $o->whereIn('status', [Order::PENDING, Order::ON_HOLD, Order::CONFIRMED])->whereNotIn('source', Order::COUNTER_SOURCES))->sum('qty');
            foreach (WarehouseStock::where('product_id', $pid)->get() as $ws) {
                $pieces = ProductSerial::where('product_id', $pid)->where('warehouse_id', $ws->warehouse_id)->where('status', ProductSerial::IN_STOCK)->count();
                $this->assertGreaterThanOrEqual((int) $ws->qty, $pieces, "product {$pid} warehouse {$ws->warehouse_id}");
                $this->assertLessThanOrEqual((int) $ws->qty + $held, $pieces, "product {$pid} warehouse {$ws->warehouse_id}");
            }
        }
        // হিসাব: ডেবিট = ক্রেডিট
        $t = DB::table('journal_lines')->selectRaw('sum(debit) d, sum(credit) c')->first();
        $this->assertEqualsWithDelta((float) $t->d, (float) $t->c, 0.01);
        $this->assertGreaterThan(0, (float) $t->d);
    }
}
