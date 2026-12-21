<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v1.36.0 (মালিক 2026-12-22): ইনভয়েস/কাস্টমার ধরে টাকা নেয়া, সাপ্লায়ারকে টাকা দেয়া, সাপ্লায়ারকে মাল ফেরত।
 * - order_payments / supplier_payments: receipt_no (এক রসিদে কয়েকটা বিলের টাকা) + note
 * - purchases.returned_amount: সাপ্লায়ারকে ফেরত দেয়া মালের দাম — বাকি = total − paid − returned_amount
 * - purchase_returns / purchase_return_items: সাপ্লায়ারকে মাল ফেরত (স্টক বের হয়, বাকি কমে)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_payments', function (Blueprint $t) {
            $t->string('receipt_no', 30)->nullable()->after('reference')->index();
            $t->string('note', 255)->nullable()->after('receipt_no');
        });
        Schema::table('supplier_payments', function (Blueprint $t) {
            $t->string('receipt_no', 30)->nullable()->after('reference')->index();
            $t->string('note', 255)->nullable()->after('receipt_no');
        });
        Schema::table('purchases', function (Blueprint $t) {
            $t->decimal('returned_amount', 12, 2)->default(0)->after('paid');
        });

        Schema::create('purchase_returns', function (Blueprint $t) {
            $t->id();
            $t->string('return_no', 30)->unique();
            $t->foreignId('purchase_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->date('return_date');
            $t->decimal('amount', 12, 2);                 // ফেরত মালের দাম (সাপ্লায়ারের কাছে পাওনা কমে)
            $t->decimal('refund_amount', 12, 2)->default(0); // বিল আগেই শোধ থাকলে সাপ্লায়ার যে টাকা ফেরত দিল
            $t->foreignId('refund_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->string('reason', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description');
            $t->decimal('qty', 12, 3);
            $t->decimal('unit_cost', 12, 2);
            $t->decimal('line_total', 12, 2);
            $t->json('serials')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn('returned_amount'));
        Schema::table('supplier_payments', fn (Blueprint $t) => $t->dropColumn(['receipt_no', 'note']));
        Schema::table('order_payments', fn (Blueprint $t) => $t->dropColumn(['receipt_no', 'note']));
    }
};
