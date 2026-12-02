<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ফেজ ১২ — Returns & Damage।
 * return_requests (কাস্টমার রিটার্ন + কুরিয়ার RTO) · return_items (QC) · damage_records (নষ্ট মাল ও তার নিষ্পত্তি)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();
            $table->string('return_no', 30)->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('type', ['customer', 'courier_rto'])->default('customer')->index();
            $table->enum('status', ['requested', 'approved', 'rejected', 'received', 'completed', 'cancelled'])->default('requested')->index();
            $table->string('reason', 40)->nullable();
            $table->text('reason_note')->nullable();
            $table->json('photos')->nullable();
            $table->enum('requested_via', ['customer', 'admin', 'system'])->default('admin');
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();     // কোথায় গ্রহণ
            $table->enum('refund_method', ['none', 'cash', 'bkash', 'bank', 'wallet', 'exchange'])->nullable();
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->foreignId('refund_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('refund_reference', 100)->nullable();
            $table->foreignId('exchange_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->boolean('revenue_recognized')->default(false); // গ্রহণের সময় অর্ডারের বিক্রি বইয়ে ছিল কিনা (হিসাবের পথ বাছাই)
            $table->text('admin_note')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('received_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 10, 2)->default(0);
            $table->decimal('unit_cost', 10, 2)->nullable();
            $table->enum('condition', ['pending', 'restock', 'damaged', 'repair', 'supplier'])->default('pending');
        });

        Schema::create('damage_records', function (Blueprint $table) {
            $table->id();
            $table->string('damage_no', 30)->unique();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->decimal('unit_cost', 10, 2)->default(0);
            $table->enum('source', ['warehouse', 'return'])->default('warehouse');
            $table->foreignId('return_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 40);
            $table->text('note')->nullable();
            $table->string('photo')->nullable();
            // written_off = ক্ষতি হিসাবে · repair = মেরামতে · to_supplier = সাপ্লায়ারকে ফেরত পাঠাতে হবে
            // returned_to_supplier · sold_clearance · repaired (আবার স্টকে)
            $table->enum('status', ['written_off', 'repair', 'to_supplier', 'returned_to_supplier', 'sold_clearance', 'repaired'])->default('written_off')->index();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('recovered', 12, 2)->default(0);   // সাপ্লায়ার ক্রেডিট / ক্লিয়ারেন্স বিক্রির টাকা
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('damage_records');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('return_requests');
    }
};
