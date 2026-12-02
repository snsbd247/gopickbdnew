<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ফেজ ১৫ — Multi-vendor + Commission (মডিউল ডিফল্ট বন্ধ, Platform owner চালু করে)।
 * ডেলিভারি প্ল্যাটফর্ম করে: ভেন্ডর মাল গুদামে দেয়, অর্ডার একই `orders` টেবিলে, আইটেমে vendor_id।
 * কমিশন ডেলিভারিতে হিসাব (vendor_earnings), রিটার্নে উল্টো; সেটেলমেন্টে ভেন্ডর ওয়ালেটে; ওয়ালেট থেকে payout।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('type', ['admin', 'customer', 'vendor'])->default('customer')->change();
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('shop_name');
            $table->string('slug')->unique();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('logo')->nullable();
            $table->text('description')->nullable();
            $table->string('nid', 30)->nullable();
            $table->string('trade_license', 60)->nullable();
            $table->string('status', 20)->default('pending')->index();      // pending, approved, suspended, rejected
            $table->string('commission_type', 10)->nullable();             // percent / fixed (null = ক্যাটাগরি/ডিফল্ট)
            $table->decimal('commission_value', 10, 2)->nullable();
            $table->string('payout_method', 20)->nullable();               // bkash, nagad, bank
            $table->string('payout_account')->nullable();                  // নম্বর / অ্যাকাউন্ট নং
            $table->string('payout_details')->nullable();                  // ব্যাংক, শাখা, নাম
            $table->text('admin_note')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->after('brand_id')->constrained()->nullOnDelete();
            $table->string('approval_status', 20)->default('approved')->after('status')->index(); // ভেন্ডরের প্রোডাক্ট: pending → approved/rejected
            $table->string('approval_note')->nullable()->after('approval_status');
            $table->string('commission_type', 10)->nullable();
            $table->decimal('commission_value', 10, 2)->nullable();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->string('commission_type', 10)->nullable();
            $table->decimal('commission_value', 10, 2)->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->after('product_variant_id')->constrained()->nullOnDelete();
        });

        // প্রতিটা বিক্রি (+) আর রিটার্ন (−) আলাদা লাইন; সেটেলমেন্টে pending → settled (ওয়ালেটে জমা)
        Schema::create('vendor_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);                                    // sale, reversal
            $table->integer('qty');
            $table->decimal('sale_amount', 12, 2);                         // বিক্রির টাকা (রিটার্নে −)
            $table->string('commission_type', 10);
            $table->decimal('commission_rate', 10, 2);
            $table->string('commission_source', 10);                       // product, category, vendor, default
            $table->decimal('commission', 12, 2);                          // প্ল্যাটফর্মের (রিটার্নে −)
            $table->decimal('earning', 12, 2);                             // ভেন্ডরের = বিক্রি − কমিশন (রিটার্নে −)
            $table->string('status', 10)->default('pending')->index();     // pending, settled
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('wallet_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['vendor_id', 'status']);
        });

        Schema::create('vendor_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('payout_no', 20)->unique();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->nullable();
            $table->string('account')->nullable();
            $table->string('status', 12)->default('requested')->index();   // requested, paid, rejected
            $table->foreignId('paid_from_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('reference')->nullable();                       // TrxID
            $table->string('note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_payouts');
        Schema::dropIfExists('vendor_earnings');
        Schema::table('order_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('vendor_id'));
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn(['commission_type', 'commission_value']));
        Schema::table('products', function (Blueprint $t) {
            $t->dropConstrainedForeignId('vendor_id');
            $t->dropColumn(['approval_status', 'approval_note', 'commission_type', 'commission_value']);
        });
        Schema::dropIfExists('vendors');
        // ভেন্ডর-লগইন থাকলে enum ছোট করা যায় না — নিষ্ক্রিয় কাস্টমার করে দেয়া
        \Illuminate\Support\Facades\DB::table('users')->where('type', 'vendor')->update(['type' => 'customer', 'is_active' => false]);
        Schema::table('users', fn (Blueprint $t) => $t->enum('type', ['admin', 'customer'])->default('customer')->change());
    }
};
