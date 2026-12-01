<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ফেজ ২: কাস্টমার, ডেলিভারি জোন, কুপন, অর্ডার, অর্ডার আইটেম, স্ট্যাটাস হিস্ট্রি, ব্লকলিস্ট।
     * সব সোর্সের (website / landing_page / whatsapp / facebook / phone) অর্ডার একই orders টেবিলে।
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('phone', 15)->unique();
            $table->string('email', 191)->nullable();
            $table->enum('whatsapp_status', ['unknown', 'yes', 'no'])->default('unknown');
            $table->timestamp('whatsapp_checked_at')->nullable();
            $table->enum('preferred_locale', ['en', 'bn'])->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->string('block_reason')->nullable();
            $table->unsignedTinyInteger('last_risk_score')->nullable();
            $table->enum('last_risk_level', ['new', 'safe', 'caution', 'risky'])->nullable();
            $table->unsignedInteger('total_orders')->default(0);
            $table->unsignedInteger('delivered_orders')->default(0);
            $table->unsignedInteger('returned_orders')->default(0);
            $table->unsignedInteger('cancelled_orders')->default(0);
            $table->decimal('total_spent', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->json('name');                                   // (T)
            $table->enum('area_type', ['inside_dhaka', 'outside_dhaka', 'sub_dhaka'])->index();
            $table->decimal('charge', 10, 2)->default(0);           // মালিক অ্যাডমিন থেকে দেবেন
            $table->decimal('free_above', 10, 2)->nullable();        // এর বেশি অর্ডারে ফ্রি ডেলিভারি
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->enum('type', ['percent', 'fixed']);
            $table->decimal('value', 10, 2);
            $table->decimal('min_order', 10, 2)->default(0);
            $table->decimal('max_discount', 10, 2)->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 20)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('source', ['website', 'landing_page', 'whatsapp', 'facebook', 'phone'])->index();
            $table->unsignedBigInteger('landing_page_id')->nullable()->index(); // FK যোগ হবে ফেজ ৩-এ
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

            // অর্ডারের সময়ের কপি (কাস্টমার পরে বদলালেও অর্ডার একই থাকে)
            $table->string('name', 120);
            $table->string('phone', 15)->index();
            $table->string('email', 191)->nullable();
            $table->text('address');
            $table->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('area_type', ['inside_dhaka', 'outside_dhaka', 'sub_dhaka']);
            $table->unsignedInteger('pathao_city_id')->nullable();
            $table->unsignedInteger('pathao_zone_id')->nullable();
            $table->unsignedInteger('pathao_area_id')->nullable();

            $table->decimal('subtotal', 12, 2);
            $table->decimal('delivery_charge', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('advance_paid', 10, 2)->default(0);
            $table->decimal('cod_amount', 12, 2);
            $table->enum('payment_method', ['cod', 'bkash'])->default('cod');
            $table->enum('payment_status', ['unpaid', 'partial', 'paid', 'refunded'])->default('unpaid');
            $table->enum('status', [
                'pending', 'on_hold', 'confirmed', 'processing', 'shipped',
                'delivered', 'partial_delivered', 'returned', 'cancelled',
            ])->default('pending')->index();
            $table->boolean('stock_released')->default(false); // ক্যানসেল/রিটার্নে স্টক একবারই ফেরত যাবে

            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->text('customer_note')->nullable();
            $table->text('admin_note')->nullable();

            // ফ্রড (ফেজ ৬) — এখন খালি থাকবে
            $table->unsignedTinyInteger('risk_score')->nullable();
            $table->enum('risk_level', ['new', 'safe', 'caution', 'risky'])->nullable()->index();
            $table->unsignedBigInteger('fraud_check_id')->nullable();
            $table->boolean('is_duplicate_suspect')->default(false);

            $table->string('locale', 5)->default('en');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->string('fbclid')->nullable();

            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['source', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');      // স্ন্যাপশট (অর্ডারের ভাষায়)
            $table->string('variant_label')->nullable();
            $table->string('sku', 64)->nullable();
            $table->decimal('unit_price', 10, 2);
            $table->unsignedInteger('qty');
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('note')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('source', ['admin', 'system', 'courier_webhook', 'customer'])->default('system');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('blocked_entries', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['phone', 'ip']);
            $table->string('value', 64);
            $table->string('reason')->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['type', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_entries');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('delivery_zones');
        Schema::dropIfExists('customers');
    }
};
