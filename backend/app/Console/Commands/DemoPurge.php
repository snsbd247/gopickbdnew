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
    protected $signature = 'demo:purge {--force : জিজ্ঞেস না করে মুছবে}';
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

            DB::table('demo_records')->delete();
        });

        Storage::disk('public')->deleteDirectory('demo');
        $this->info("Demo data removed ({$total} records). Delivery zone charges were kept — edit them in admin.");

        return self::SUCCESS;
    }
}
