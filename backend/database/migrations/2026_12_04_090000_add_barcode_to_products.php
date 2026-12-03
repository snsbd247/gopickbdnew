<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** প্রোডাক্ট/ভ্যারিয়েন্টের নিজস্ব বারকোড (EAN-13/UPC) — POS স্ক্যান (plan.md §১৪.ঘ) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->string('barcode', 64)->nullable()->unique()->after('sku');
        });
        Schema::table('product_variants', function (Blueprint $t) {
            $t->string('barcode', 64)->nullable()->unique()->after('sku');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn('barcode'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('barcode'));
    }
};
