<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Order Details স্যাম্পল: ঠিকানার District / Upazila / Area আলাদা দেখানো (ঐচ্ছিক) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('district', 80)->nullable()->after('address');
            $table->string('upazila', 80)->nullable()->after('district');
            $table->string('area', 120)->nullable()->after('upazila');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['district', 'upazila', 'area']));
    }
};
