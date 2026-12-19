<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gift cards & vouchers (মডিউল gift_cards, v1.24.0): কোড দিলে পুরো টাকা কাস্টমারের Wallet-এ যায়,
 * সেখান থেকে ওয়েবসাইট/দোকানে খরচ। টাকার জিনিস, তাই শুধু মূল সাইটে লেখা হয় (শাখার PC-তে নয়)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();          // বড় হাতের, ড্যাশ ছাড়া
            $table->decimal('amount', 12, 2);
            $table->boolean('is_paid')->default(true);     // বিক্রি (টাকা নেওয়া) না প্রোমো ভাউচার (ফ্রি)
            $table->string('payment_method', 20)->nullable();
            $table->string('payment_ref', 100)->nullable();
            $table->string('recipient_name', 120)->nullable();
            $table->string('recipient_phone', 15)->nullable();
            $table->string('note', 255)->nullable();
            $table->date('expires_at')->nullable();
            $table->string('status', 12)->default('active')->index(); // active, redeemed, disabled
            $table->timestamp('redeemed_at')->nullable();
            $table->foreignId('redeemed_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('redeemed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_cards');
    }
};
