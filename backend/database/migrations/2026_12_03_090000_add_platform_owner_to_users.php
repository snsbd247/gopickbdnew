<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ফেজ ৯ — White-label: Platform owner (সফটওয়্যারের মালিক, ক্লায়েন্টের Super Admin-এর উপরে)।
 * শুধু `php artisan app:platform-owner` দিয়ে দেয়া যায়; অ্যাডমিন প্যানেল থেকে নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_owner')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_platform_owner');
        });
    }
};
