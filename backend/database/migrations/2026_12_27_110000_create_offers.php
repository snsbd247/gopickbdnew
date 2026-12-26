<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offers (মডিউল offers, plan.md §১৪.ট-২, v1.44.0): Flash sale, Buy X get Y, Combo, Free gift।
 * দাম সবসময় সার্ভারে (PriceCalculator → Offers)। ছাড় অর্ডারের discount-এ (offer_discount আলাদা করে রাখা), ফ্রি গিফট ৳0-এর লাইন।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('type', 10); // flash, bogo, combo, gift
            $t->boolean('is_active')->default(true);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->json('channels')->nullable(); // ["web","pos"]
            $t->boolean('allow_coupon')->default(true);
            // flash: product (+variant) দাম/%; bogo: product = কিনতে হবে, reward = পাবে; gift: reward = উপহার
            $t->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('reward_product_id')->nullable()->constrained('products')->cascadeOnDelete();
            $t->decimal('buy_qty', 10, 3)->nullable();
            $t->decimal('get_qty', 10, 3)->nullable();
            $t->decimal('percent', 5, 2)->nullable(); // flash % ছাড়, bogo-তে পুরস্কারের % ছাড় (100 = ফ্রি)
            $t->decimal('price', 12, 2)->nullable(); // flash নির্দিষ্ট দাম, combo-র দাম
            $t->decimal('min_amount', 12, 2)->nullable(); // gift: এর বেশি কিনলে
            $t->json('items')->nullable(); // combo: [{product_id, qty}]
            $t->decimal('limit_qty', 10, 3)->nullable(); // flash: কয়টা পর্যন্ত
            $t->decimal('sold_qty', 10, 3)->default(0);
            $t->unsignedInteger('orders_count')->default(0);
            $t->decimal('discount_given', 12, 2)->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['type', 'is_active']);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->decimal('offer_discount', 12, 2)->default(0)->after('discount');
            $t->json('offers')->nullable()->after('offer_discount'); // [{id, name, saving}]
        });
        Schema::table('order_items', function (Blueprint $t) {
            $t->unsignedBigInteger('offer_id')->nullable()->after('product_variant_id'); // flash দাম / ফ্রি গিফট
            $t->boolean('is_gift')->default(false)->after('offer_id');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn(['offer_id', 'is_gift']));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['offer_discount', 'offers']));
        Schema::dropIfExists('offers');
    }
};
