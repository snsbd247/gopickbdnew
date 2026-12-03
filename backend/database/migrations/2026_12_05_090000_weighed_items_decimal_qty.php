<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ওজনে বিক্রি (plan.md §১৪.ঙ-ক): পরিমাণ আর স্টক দশমিকে (৩ ঘর, যেমন 1.250 kg)।
 * পুরনো পূর্ণসংখ্যা ঠিক থাকে (২ → 2.000)। পণ্যে একক, "ওজনে বিক্রি", সর্বনিম্ন আর ধাপ।
 */
return new class extends Migration
{
    /** টেবিল => [কলাম => [nullable, default]] */
    private const COLS = [
        'products' => ['stock' => [false, 0], 'reorder_level' => [true, null]],
        'product_variants' => ['stock' => [false, 0]],
        'order_items' => ['qty' => [false, null]],
        'purchase_items' => ['qty' => [false, null]],
        'warehouse_stocks' => ['qty' => [false, 0]],
        'stock_movements' => ['qty' => [false, null], 'stock_after' => [false, null]],
        'stock_transfer_items' => ['qty' => [false, null]],
        'stock_count_items' => ['system_qty' => [false, null], 'counted_qty' => [true, null]],
        'product_batches' => ['qty_received' => [false, null], 'qty_left' => [false, null]],
        'return_items' => ['qty' => [false, null]],
        'damage_records' => ['qty' => [false, null]],
        'vendor_earnings' => ['qty' => [false, null]],
    ];

    public function up(): void
    {
        foreach (self::COLS as $table => $cols) {
            Schema::table($table, function (Blueprint $t) use ($cols) {
                foreach ($cols as $col => [$nullable, $default]) {
                    $c = $t->decimal($col, 12, 3);
                    $nullable ? $c->nullable() : null;
                    $default !== null ? $c->default($default) : null;
                    $c->change();
                }
            });
        }

        Schema::table('products', function (Blueprint $t) {
            $t->string('unit', 10)->default('pcs')->after('stock');          // pcs, kg, g, litre, ml, dozen, pack
            $t->boolean('sold_by_weight')->default(false)->after('unit');    // দশমিকে বিক্রি (দাঁড়িপাল্লা)
            $t->decimal('qty_min', 10, 3)->nullable()->after('sold_by_weight');  // ওয়েবসাইটে সর্বনিম্ন (যেমন 0.250)
            $t->decimal('qty_step', 10, 3)->nullable()->after('qty_min');        // ওয়েবসাইটে ধাপ (যেমন 0.250)
            $t->string('scale_code', 10)->nullable()->after('qty_step')->index(); // লেবেল-পাল্লার পণ্য কোড (PLU)
        });
        // বিক্রির সময়ের একক (রসিদ/ইনভয়েসে "1.25 kg"); পিসে null
        Schema::table('order_items', fn (Blueprint $t) => $t->string('unit', 10)->nullable()->after('qty'));
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('unit'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['unit', 'sold_by_weight', 'qty_min', 'qty_step', 'scale_code']));
    }
};
