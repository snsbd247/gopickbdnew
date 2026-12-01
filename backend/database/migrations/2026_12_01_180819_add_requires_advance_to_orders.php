<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** COD অর্ডারে ডেলিভারি চার্জ বিকাশে অগ্রিম লাগবে কিনা (প্রোডাক্ট/ল্যান্ডিং/ফ্রড নিয়ম) */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('requires_advance')->default(false)->after('cod_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('requires_advance'));
    }
};
