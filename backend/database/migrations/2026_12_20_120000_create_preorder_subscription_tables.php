<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-order & subscription (মডিউল preorder, v1.25.0, plan.md §১৪.জ-৩)।
 * - Pre-order: পণ্যে `preorder` চালু থাকলে স্টক না থাকলেও অর্ডার নেয়া যায় (স্টক ঋণাত্মক = কত পিস আনতে হবে); অর্ডারে `is_preorder`।
 * - Subscription: একই অর্ডার প্রতি সপ্তাহ / ২ সপ্তাহ / মাসে নিজে থেকে (`subscriptions:run`, দৈনিক) — অর্ডারের source `subscription`।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('preorder')->default(false)->after('require_advance');
            $t->date('preorder_ships_on')->nullable()->after('preorder'); // কবে নাগাদ পাঠানো যাবে (দেখানোর জন্য)
        });

        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('phone', 15)->index();
            $t->string('address', 500);
            $t->foreignId('delivery_zone_id')->constrained()->restrictOnDelete();
            $t->json('items');                                   // [{product_id, variant_id, qty}] — দাম প্রতিবার এখনকার
            $t->string('every', 10);                             // week / 2weeks / month
            $t->date('next_on')->index();
            $t->string('status', 10)->default('active')->index(); // active / paused / cancelled
            $t->unsignedInteger('orders_count')->default(0);
            $t->foreignId('from_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $t->foreignId('last_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $t->string('last_error', 255)->nullable();
            $t->timestamp('last_run_at')->nullable();
            $t->string('note', 255)->nullable();
            $t->string('locale', 5)->default('en');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->boolean('is_preorder')->default(false)->index()->after('is_duplicate_suspect');
            // FK নয়: অর্ডার শাখার PC-তে সিংক হয়, সাবস্ক্রিপশন শুধু মূল সাইটে
            $t->unsignedBigInteger('subscription_id')->nullable()->index()->after('is_preorder');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone','admin','pos','subscription') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('orders')->where('source', 'subscription')->update(['source' => 'website']);
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone','admin','pos') NOT NULL");
        }
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['subscription_id']);
            $t->dropIndex(['is_preorder']);
            $t->dropColumn(['subscription_id', 'is_preorder']);
        });
        Schema::dropIfExists('subscriptions');
        Schema::table('products', function (Blueprint $t) {
            $t->dropColumn(['preorder', 'preorder_ships_on']);
        });
    }
};
