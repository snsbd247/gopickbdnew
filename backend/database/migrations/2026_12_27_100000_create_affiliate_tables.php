<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Affiliate / Reseller (মডিউল affiliate, plan.md §১৪.ট-১, v1.44.0)।
 * affiliates = কাস্টমারের affiliate অ্যাকাউন্ট; affiliate_referrals = প্রতি অর্ডারে কমিশন; affiliate_payouts = টাকা তোলা।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('code', 16)->unique();
            $t->string('status', 12)->default('pending'); // pending, approved, rejected, suspended
            $t->decimal('rate', 5, 2)->nullable(); // NULL = ক্যাটাগরি/ডিফল্ট %
            $t->string('payout_method', 10)->nullable(); // bkash, nagad, bank
            $t->string('payout_account', 150)->nullable();
            $t->string('note', 255)->nullable();
            $t->unsignedInteger('clicks')->default(0);
            $t->timestamp('applied_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('status');
        });

        Schema::create('affiliate_referrals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $t->decimal('base_amount', 12, 2); // কমিশন যার উপর (subtotal − ছাড়)
            $t->decimal('amount', 12, 2);
            $t->string('status', 12)->default('pending'); // pending, earned, available, cancelled
            $t->timestamp('earned_at')->nullable();
            $t->timestamp('available_at')->nullable();
            $t->timestamps();
            $t->index(['affiliate_id', 'status']);
        });

        Schema::create('affiliate_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('affiliate_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->string('method', 10); // bkash, nagad, bank, cash, wallet
            $t->string('account_no', 150)->nullable();
            $t->string('status', 12)->default('requested'); // requested, paid, rejected
            $t->string('reference', 100)->nullable();
            $t->string('note', 255)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['affiliate_id', 'status']);
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('affiliate_id')->nullable()->after('landing_page_id')->constrained()->nullOnDelete();
        });
        Schema::table('categories', function (Blueprint $t) {
            $t->decimal('affiliate_rate', 5, 2)->nullable(); // NULL = ডিফল্ট %
        });
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn('affiliate_rate'));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('affiliate_id');
        });
        Schema::dropIfExists('affiliate_payouts');
        Schema::dropIfExists('affiliate_referrals');
        Schema::dropIfExists('affiliates');
    }
};
