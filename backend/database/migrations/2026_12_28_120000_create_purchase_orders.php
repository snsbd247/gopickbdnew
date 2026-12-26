<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Purchase orders (মডিউল purchase_orders, plan.md §১৪.ট-৬): সাপ্লায়ারকে অর্ডার → যতটা আসে ততটার purchase */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('order_no', 20)->unique();   // SO-00001
            $t->string('token', 40)->unique();      // সাপ্লায়ারের পাতা /po/{token}
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->date('order_date');
            $t->date('expected_on')->nullable();
            $t->string('status', 15)->default('draft')->index(); // draft/sent/partial/received/cancelled
            $t->decimal('total', 14, 2)->default(0);
            $t->text('note')->nullable();           // সাপ্লায়ার দেখেন
            $t->timestamp('sent_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description', 255);
            $t->decimal('qty', 12, 3);
            $t->decimal('received_qty', 12, 3)->default(0);
            $t->decimal('unit_cost', 12, 2)->default(0);
        });
        Schema::create('purchase_order_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_receipts');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
