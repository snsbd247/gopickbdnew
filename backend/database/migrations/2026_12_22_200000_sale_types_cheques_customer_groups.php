<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v1.37.0 (মালিক 2026-12-22): বিক্রির ধরন, চেক (পাস না হওয়া পর্যন্ত বাকি), কাস্টমার গ্রুপ ধরে দাম।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->string('sale_type', 10)->nullable()->after('source'); // cash, credit, cheque, card, bank, mixed (দোকানের বিক্রি)
        });

        Schema::create('customer_groups', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->string('price_basis', 12)->default('retail'); // retail | wholesale | discount
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::table('customers', function (Blueprint $t) {
            $t->foreignId('customer_group_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::create('product_group_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('vkey')->default(0); // ভ্যারিয়েন্ট না থাকলে 0 (unique-এর জন্য)
            $t->foreignId('customer_group_id')->constrained()->cascadeOnDelete();
            $t->decimal('price', 12, 2);
            $t->timestamps();
            $t->unique(['product_id', 'vkey', 'customer_group_id']);
        });

        Schema::create('cheques', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('cheque_no', 50);
            $t->string('bank_name', 100);
            $t->date('cheque_date');
            $t->decimal('amount', 12, 2);
            $t->string('status', 10)->default('pending')->index(); // pending | cleared | bounced
            $t->timestamp('settled_at')->nullable();
            $t->string('receipt_no', 30)->nullable();
            $t->string('note', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cheques');
        Schema::dropIfExists('product_group_prices');
        Schema::table('customers', fn (Blueprint $t) => $t->dropConstrainedForeignId('customer_group_id'));
        Schema::dropIfExists('customer_groups');
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('sale_type'));
    }
};
