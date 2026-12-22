<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v1.38.0 — Developer (Platform owner/Super Admin-এর উপরে): শুধু Developer মডিউল চালু/বন্ধ আর সাবস্ক্রিপশনের মেয়াদ বদলাতে পারে,
 * মেয়াদ শেষেও ঢুকতে পারে। শুধু `php artisan app:developer` দিয়ে দেয়া যায়। আগে মডিউলের ক্ষমতা Platform owner-এর ছিল,
 * তাই এখনকার Platform owner-রা শুরুতে Developer-ও হয় (কেউ মডিউল পেজ হারায় না); `app:developer --revoke` দিয়ে সরানো যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_developer')->default(false)->after('is_platform_owner');
        });
        DB::table('users')->where('is_platform_owner', true)->update(['is_developer' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_developer');
        });
    }
};
