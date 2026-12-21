<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** মডিউল store_sales (v1.35.0): দোকানের বিক্রি (A4 ইনভয়েস) — orders.source-এ 'store' */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone','admin','pos','subscription','field','store') NOT NULL");
        }
        \App\Support\Permissions::sync(); // নতুন পার্মিশন "sales" — রোলের ডিফল্টসহ
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('orders')->where('source', 'store')->update(['source' => 'pos']);
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone','admin','pos','subscription','field') NOT NULL");
        }
    }
};
