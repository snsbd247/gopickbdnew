<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * নিরাপত্তা অডিট — ওয়ালেট কার থেকে কাটা হয়েছে (orders.wallet_customer_id)।
 * চেকআউটের ফোন অন্যের হলে orders.customer_id = ফোনের কাস্টমার, কিন্তু ওয়ালেট কাটে লগইন করা ক্রেতার।
 * বাতিল/রিটার্নের ফেরত আর ক্যাশব্যাক এখন এই কাস্টমারের ওয়ালেটে যায়; null = পুরনো অর্ডার (আগের মতো customer_id)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('wallet_customer_id')->nullable()->after('wallet_used')->constrained('customers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('wallet_customer_id');
        });
    }
};
