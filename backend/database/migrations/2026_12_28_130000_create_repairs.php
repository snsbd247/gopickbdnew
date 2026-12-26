<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Repair / Service center (মডিউল repairs, plan.md §১৪.ট-৭) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('job_no', 20)->unique();    // JC-00001
            $t->string('token', 20)->unique();     // কাস্টমারের পাতা /job/{token}
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('phone', 15)->index();
            $t->string('address', 500)->nullable();
            $t->string('device_type', 80);
            $t->string('brand', 80)->nullable();
            $t->string('model', 120)->nullable();
            $t->string('serial', 100)->nullable()->index();
            $t->foreignId('product_serial_id')->nullable()->constrained()->nullOnDelete(); // নিজের বিক্রি করা পিস
            $t->boolean('in_warranty')->default(false);
            $t->text('problem');
            $t->string('accessories', 500)->nullable(); // সাথে কী কী জমা নেয়া হলো
            $t->decimal('estimate', 12, 2)->nullable();
            $t->decimal('service_charge', 12, 2)->default(0);
            $t->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete(); // পার্টস যে গুদাম থেকে
            $t->date('promised_on')->nullable();
            $t->string('status', 20)->default('received')->index();
            $t->string('note', 1000)->nullable();       // ভেতরের নোট
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete(); // বিল
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('closed_at')->nullable();     // Delivered / Cancelled
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('repair_parts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('repair_job_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 255);
            $t->decimal('qty', 12, 3);
            $t->string('unit', 10)->nullable();
            $t->decimal('unit_price', 12, 2)->default(0);
            $t->decimal('unit_cost', 12, 2)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('repair_payments', function (Blueprint $t) { // অগ্রিম (ফেরত হলে ঋণাত্মক); বিলের টাকা order_payments-এ
            $t->id();
            $t->foreignId('repair_job_id')->constrained()->cascadeOnDelete();
            $t->string('method', 20);
            $t->decimal('amount', 12, 2);
            $t->string('reference', 100)->nullable();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('repair_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('repair_job_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20)->nullable();
            $t->string('note', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_events');
        Schema::dropIfExists('repair_payments');
        Schema::dropIfExists('repair_parts');
        Schema::dropIfExists('repair_jobs');
    }
};
