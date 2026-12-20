<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wholesale & dealer (মডিউল wholesale, v1.27.0, plan.md §১৪.জ-৫)।
 * - customers: ডিলারের আবেদন/অনুমোদন, দোকানের নাম, বাকির সীমা।
 * - products / product_variants: ডিলারের দাম আর সর্বনিম্ন পরিমাণ।
 * - orders.is_wholesale: ডিলারের দামে বিক্রি (চিহ্ন আর রিপোর্ট)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->string('dealer_status', 10)->nullable()->index()->after('loyalty_points'); // pending / approved / rejected
            $t->string('business_name', 150)->nullable()->after('dealer_status');
            $t->string('dealer_note', 255)->nullable()->after('business_name');
            $t->decimal('credit_limit', 12, 2)->nullable()->after('dealer_note');      // POS-এ বাকির সর্বোচ্চ (NULL = সীমা নেই)
            $t->timestamp('dealer_applied_at')->nullable()->after('credit_limit');
            $t->timestamp('dealer_approved_at')->nullable()->after('dealer_applied_at');
        });
        Schema::table('products', function (Blueprint $t) {
            $t->decimal('wholesale_price', 12, 2)->nullable()->after('sale_price');
            $t->decimal('wholesale_min_qty', 10, 3)->nullable()->after('wholesale_price'); // এর কম হলে খুচরা দাম
        });
        Schema::table('product_variants', function (Blueprint $t) {
            $t->decimal('wholesale_price', 12, 2)->nullable()->after('sale_price');
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->boolean('is_wholesale')->default(false)->index()->after('is_preorder');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['is_wholesale']);
            $t->dropColumn('is_wholesale');
        });
        Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn('wholesale_price'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['wholesale_price', 'wholesale_min_qty']));
        Schema::table('customers', function (Blueprint $t) {
            $t->dropIndex(['dealer_status']);
            $t->dropColumn(['dealer_status', 'business_name', 'dealer_note', 'credit_limit', 'dealer_applied_at', 'dealer_approved_at']);
        });
    }
};
