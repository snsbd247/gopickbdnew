<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ফেজ ১৩ — Wallet। মালিক (কাস্টমার; ফেজ ১৫-এ ভেন্ডর) অনুযায়ী একটা ওয়ালেট, আর অপরিবর্তনীয় লেনদেনের লেজার।
 * কাস্টমারের ওয়ালেট = store credit (নগদে তোলা যায় না) — মালিকের সিদ্ধান্ত।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->morphs('owner');                         // Customer (পরে Vendor)
            $table->decimal('balance', 12, 2)->default(0);   // লেনদেনের যোগফল (একই লেনদেনে আপডেট হয়)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['owner_type', 'owner_id']);
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);                // + জমা, − খরচ
            $table->decimal('balance_after', 12, 2);
            $table->string('type', 30)->index();             // refund, cashback, cashback_reversal, admin_credit, admin_debit, order_payment, order_refund, payout …
            $table->nullableMorphs('reference');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('wallet_used', 12, 2)->default(0)->after('advance_paid'); // ওয়ালেট থেকে দেয়া (advance_paid-এর ভেতরেই ধরা)
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('wallet_used'));
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
    }
};
