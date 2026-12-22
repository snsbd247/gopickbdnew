<?php

namespace App\Console\Commands;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DemoRecord;
use App\Models\FraudCheck;
use App\Models\IncompleteOrder;
use App\Models\LandingPage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** LiveDemoSeeder-এর সব ডেমো ডাটা মুছে ফেলে (আসল ডাটা ছোঁয় না) */
class DemoPurge extends Command
{
    protected $signature = 'demo:purge {--force : Delete without asking}';
    protected $description = 'Delete all demo data created by LiveDemoSeeder';

    public function handle(): int
    {
        $total = DB::table('demo_records')->count();
        if ($total === 0) {
            $this->info('No demo data found.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm("Delete {$total} demo records permanently?")) {
            return self::FAILURE;
        }

        DB::transaction(function () {
            $ids = fn (string $class) => DemoRecord::idsOf($class);
            $journals = function (string $class, array $ids) {
                foreach (array_chunk($ids, 500) as $chunk) {
                    \App\Models\JournalEntry::where('source_type', (new $class)->getMorphClass())->whereIn('source_id', $chunk)->delete(); // লাইন cascade
                }
            };

            // ভেতরের কাজের ডেমো (GroceryOpsDemoSeeder): হিসাবের এন্ট্রিসহ
            foreach ([\App\Models\SupplierPayment::class, \App\Models\Purchase::class, \App\Models\Expense::class] as $class) {
                $journals($class, $ids($class));
            }
            \App\Models\SupplierPayment::whereIn('id', $ids(\App\Models\SupplierPayment::class))->delete();
            \App\Models\ProductBatch::whereIn('purchase_id', $ids(\App\Models\Purchase::class))->delete();
            \App\Models\Purchase::whereIn('id', $ids(\App\Models\Purchase::class))->delete(); // আইটেম cascade
            \App\Models\Supplier::whereIn('id', $ids(\App\Models\Supplier::class))->doesntHave('purchases')->delete();
            \Illuminate\Support\Facades\DB::table('expenses')->whereIn('id', $ids(\App\Models\Expense::class))->delete(); // উল্টো এন্ট্রি না বানিয়ে
            \App\Models\Employee::whereIn('id', $ids(\App\Models\Employee::class))->delete(); // হাজিরা cascade
            \App\Models\PosCashMovement::whereIn('id', $ids(\App\Models\PosCashMovement::class))->delete();

            // শোরুমের ডেমো (ComputerDemoSeeder): ওয়ারেন্টি ক্লেইম আর সিরিয়াল (ঘটনা cascade)
            \App\Models\WarrantyClaim::whereIn('id', $ids(\App\Models\WarrantyClaim::class))->delete();
            foreach (array_chunk($ids(\App\Models\ProductSerial::class), 500) as $chunk) {
                \App\Models\ProductSerial::whereIn('id', $chunk)->delete();
            }

            // অর্ডার আগে (আইটেম, হিস্ট্রি, শিপমেন্ট, কল cascade হয়)
            foreach (array_chunk($ids(Order::class), 500) as $chunk) {
                Order::withTrashed()->whereIn('id', $chunk)->forceDelete();
            }
            // মুদি ডেমোর POS শিফট আর কাউন্টার (অর্ডার মোছার পরে)
            \App\Models\PosSession::whereIn('id', $ids(\App\Models\PosSession::class))->delete();
            \App\Models\PosTerminal::whereIn('id', $ids(\App\Models\PosTerminal::class))->doesntHave('sessions')->delete();
            IncompleteOrder::whereIn('id', $ids(IncompleteOrder::class))->delete();
            FraudCheck::whereIn('id', $ids(FraudCheck::class))->delete();
            Review::whereIn('id', $ids(Review::class))->delete();
            Customer::whereIn('id', $ids(Customer::class))->doesntHave('orders')->delete(); // আসল অর্ডার থাকলে রেখে দেয়
            LandingPage::withTrashed()->whereIn('id', $ids(LandingPage::class))->forceDelete();
            // আসল অর্ডার/পারচেজে থাকা ডেমো প্রোডাক্ট রেখে দেয় — নইলে স্টক লেজার (cascade) মুছে যেত
            foreach (array_chunk($ids(Product::class), 500) as $chunk) {
                Product::withTrashed()->whereIn('id', $chunk)
                    ->whereNotIn('id', \App\Models\OrderItem::whereNotNull('product_id')->select('product_id'))
                    ->whereNotIn('id', \App\Models\PurchaseItem::whereNotNull('product_id')->select('product_id'))
                    ->forceDelete();
            }
            // সাব-ক্যাটাগরি আগে, তারপর মূল
            $cats = $ids(Category::class);
            // আসল প্রোডাক্ট রাখা ক্যাটাগরি থেকে যায়
            Category::whereIn('id', $cats)->whereNotNull('parent_id')->doesntHave('products')->delete();
            Category::whereIn('id', $cats)->doesntHave('children')->doesntHave('products')->delete();
            Banner::whereIn('id', $ids(Banner::class))->delete();
            Coupon::whereIn('id', $ids(Coupon::class))->delete();
            User::whereIn('id', $ids(User::class))->delete();

            // মুছে যাওয়া প্রোডাক্টের স্টক বদলের (নষ্ট/ওজন কমা) হিসাবের এন্ট্রি
            \App\Models\JournalEntry::where('source_type', (new \App\Models\StockMovement)->getMorphClass())
                ->whereNotIn('source_id', DB::table('stock_movements')->select('id'))->delete();

            DB::table('demo_records')->delete();
        });

        Storage::disk('public')->deleteDirectory('demo');
        $this->info("Demo data removed ({$total} records). Delivery zone charges were kept — edit them in admin.");

        return self::SUCCESS;
    }
}
