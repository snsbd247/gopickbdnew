<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** কিস্তিতে বিক্রি (plan.md §১৪.ঠ-১৪; মডিউল emi)। কিস্তির সূচি due_instalments-এই, এখানে চুক্তি, গ্যারান্টর আর জরিমানা। */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emi_plans', function (Blueprint $t) {
            $t->id();
            $t->string('plan_no', 30)->unique();
            $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->decimal('down_payment', 12, 2)->default(0);
            $t->decimal('financed', 12, 2); // কিস্তিতে মোট
            $t->unsignedTinyInteger('months');
            $t->text('customer_nid')->nullable();   // encrypted
            $t->string('guarantor_name', 120)->nullable();
            $t->string('guarantor_phone', 20)->nullable();
            $t->string('guarantor_relation', 60)->nullable();
            $t->string('guarantor_address', 300)->nullable();
            $t->text('guarantor_nid')->nullable();  // encrypted
            $t->json('photos')->nullable();         // private storage-এর path
            $t->decimal('late_fee', 10, 2)->default(0); // প্রতি দেরি কিস্তিতে একবার
            $t->unsignedTinyInteger('grace_days')->default(0);
            $t->string('note', 500)->nullable();
            $t->date('reminded_for')->nullable(); // কোন তারিখের কিস্তির SMS গেছে
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('emi_fines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('emi_plan_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('seq'); // কোন কিস্তির
            $t->decimal('amount', 10, 2);
            $t->string('status', 10)->default('due'); // due | paid | waived
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete(); // জরিমানার রসিদ (ServiceBill)
            $t->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('settled_at')->nullable();
            $t->timestamps();
            $t->unique(['emi_plan_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emi_fines');
        Schema::dropIfExists('emi_plans');
    }
};
