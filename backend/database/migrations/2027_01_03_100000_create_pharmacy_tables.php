<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ফার্মেসি (plan.md §১৪.ঠ-৭, ৮; মডিউল pharmacy)। ওষুধ সাধারণ প্রোডাক্টই, বাড়তি তথ্য এখানে। */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medicines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('generic', 160)->index();
            $t->string('strength', 60)->nullable();
            $t->string('form', 30)->nullable();
            $t->string('company', 120)->nullable()->index();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete(); // সাধারণত কার কাছ থেকে আসে
            $t->unsignedSmallInteger('strip_size')->default(1);  // এক পাতায় কয় পিস
            $t->unsignedSmallInteger('box_strips')->default(1);  // এক বক্সে কয় পাতা
            $t->boolean('rx')->default(false);                   // প্রেসক্রিপশন লাগে
            $t->timestamps();
        });
        Schema::table('product_batches', fn (Blueprint $t) => $t->decimal('mrp', 12, 4)->nullable()->after('unit_cost')); // এক পিসের MRP
        Schema::table('purchase_items', function (Blueprint $t) {
            $t->decimal('mrp', 12, 4)->nullable();
            $t->json('pack')->nullable(); // {unit, size, qty, bonus, price, discount, mrp} — বক্স/পাতা ধরে লেখা হিসাব
        });
        Schema::table('purchases', fn (Blueprint $t) => $t->decimal('discount', 12, 2)->default(0)->after('other_cost')); // পুরো ইনভয়েসের ছাড়
        Schema::create('prescriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('doctor', 160);
            $t->string('patient', 120);
            $t->string('patient_age', 20)->nullable();
            $t->string('photo', 255)->nullable(); // private storage
            $t->string('note', 300)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('created_at');
        });
        Schema::create('refills', function (Blueprint $t) { // নিয়মিত রোগীর ওষুধ
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->decimal('per_day', 8, 2);
            $t->date('runs_out_on')->nullable()->index();
            $t->boolean('remind')->default(false); // রোগীর সম্মতি
            $t->date('reminded_for')->nullable();  // একই তারিখের জন্য দুবার SMS নয়
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['customer_id', 'product_id']);
        });
        Schema::create('company_returns', function (Blueprint $t) { // মেয়াদের আগে কোম্পানিকে ফেরত
            $t->id();
            $t->string('return_no', 40)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->string('status', 10)->default('sent'); // sent | settled
            $t->decimal('value', 12, 2);               // আমাদের কেনা দামে
            $t->decimal('received', 12, 2)->nullable();
            $t->string('settled_as', 10)->nullable();  // money | bill
            $t->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $t->date('sent_on');
            $t->date('settled_on')->nullable();
            $t->string('note', 300)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('damage_records', function (Blueprint $t) {
            $t->unsignedBigInteger('company_return_id')->nullable()->index(); // শাখার PC-তে মূল টেবিল নেই, তাই FK নয়
            $t->string('batch_no', 60)->nullable();
            $t->date('expiry_date')->nullable();
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::table('damage_records', fn (Blueprint $t) => $t->dropColumn(['company_return_id', 'batch_no', 'expiry_date']));
        foreach (['company_returns', 'refills', 'prescriptions', 'medicines'] as $x) {
            Schema::dropIfExists($x);
        }
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn('discount'));
        Schema::table('purchase_items', fn (Blueprint $t) => $t->dropColumn(['mrp', 'pack']));
        Schema::table('product_batches', fn (Blueprint $t) => $t->dropColumn('mrp'));
    }
};
