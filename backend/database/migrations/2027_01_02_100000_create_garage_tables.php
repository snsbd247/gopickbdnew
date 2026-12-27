<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** গাড়ির গ্যারেজ (মডিউল garage, plan.md §১৪.ঠ ৫, ৬, ১২)। জব কার্ড = repair_jobs; গাড়ির বাড়তি তথ্য garage_cards-এ (১:১)। */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $t) {
            $t->id();
            $t->string('plate', 40);
            $t->string('plate_key', 40)->unique(); // স্পেস, ড্যাশ, বড়-ছোট হাত বাদে
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete(); // এখনকার মালিক
            $t->string('kind', 20)->default('car');
            $t->string('brand', 80)->nullable();
            $t->string('model', 120)->nullable();
            $t->unsignedSmallInteger('year')->nullable();
            $t->string('color', 40)->nullable();
            $t->string('engine_no', 60)->nullable();
            $t->string('chassis_no', 60)->nullable();
            $t->unsignedInteger('last_km')->nullable();
            $t->date('last_km_on')->nullable();
            $t->decimal('km_per_day', 8, 2)->nullable(); // আগের ভিজিট থেকে গড়
            $t->date('next_service_on')->nullable();
            $t->unsignedInteger('next_service_km')->nullable();
            $t->date('service_due_on')->nullable()->index(); // তারিখ আর কিলোমিটার মিলিয়ে যেটা আগে
            $t->date('fitness_until')->nullable();
            $t->date('tax_until')->nullable();
            $t->date('insurance_until')->nullable();
            $t->boolean('no_reminders')->default(false);
            $t->string('note', 1000)->nullable();
            $t->timestamps();
        });
        Schema::create('garage_cards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('repair_job_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('km_in')->nullable();
            $t->unsignedTinyInteger('fuel')->nullable(); // ৮ ভাগের কত ভাগ
            $t->json('items')->nullable();               // সাথে জমা নেয়া জিনিস
            $t->timestamp('checked_in_at')->nullable();
            $t->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('inspection')->nullable();
            $t->string('bay', 60)->nullable();
            $t->foreignId('comeback_of')->nullable()->constrained('repair_jobs')->nullOnDelete();
            $t->json('final_check')->nullable();         // {লেখা: true}
            $t->timestamp('final_checked_at')->nullable();
            $t->foreignId('final_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('gate_pass_no', 20)->nullable()->unique();
            $t->timestamp('gate_out_at')->nullable();
            $t->foreignId('gate_out_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('gate_note', 300)->nullable();
            $t->timestamps();
        });
        Schema::create('garage_services', function (Blueprint $t) { // কাজের তালিকা (নাম + ডিফল্ট মজুরি)
            $t->id();
            $t->string('name', 160);
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('commission_percent', 5, 2)->nullable(); // খালি = গ্যারেজ সেটিং
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('garage_works', function (Blueprint $t) { // কার্ডের কাজ
            $t->id();
            $t->foreignId('repair_job_id')->constrained()->cascadeOnDelete();
            $t->foreignId('garage_service_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 160);
            $t->decimal('price', 12, 2)->default(0);
            $t->foreignId('mechanic_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 10)->default('todo'); // todo | doing | done
            $t->timestamp('started_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->string('note', 300)->nullable();
            $t->decimal('commission_percent', 5, 2)->nullable(); // শেষ করার সময়ের হার
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete(); // বাইরে করানো
            $t->decimal('outside_cost', 12, 2)->nullable();
            $t->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete(); // সাপ্লায়ারের দেনা
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['mechanic_id', 'status']);
            $t->index('done_at');
        });
        Schema::create('garage_parts', function (Blueprint $t) { // এস্টিমেটের পার্টস; স্টক থেকে নিলে repair_part_id বসে
            $t->id();
            $t->foreignId('repair_job_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 255);
            $t->decimal('qty', 12, 3);
            $t->string('unit', 10)->nullable();
            $t->decimal('unit_price', 12, 2)->default(0);
            $t->foreignId('repair_part_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('garage_approvals', function (Blueprint $t) { // প্রতিটা এস্টিমেট আর তার উত্তর
            $t->id();
            $t->foreignId('repair_job_id')->constrained()->cascadeOnDelete();
            $t->json('lines');
            $t->decimal('total', 12, 2);
            $t->string('status', 10)->default('waiting'); // waiting | approved | rejected | replaced
            $t->string('via', 10)->default('link');       // link | phone | counter
            $t->string('answered_name', 120)->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->string('ip', 45)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('garage_photos', function (Blueprint $t) { // দাগের ছবি — private storage
            $t->id();
            $t->foreignId('repair_job_id')->constrained()->cascadeOnDelete();
            $t->string('path', 255);
            $t->string('note', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('garage_packages', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160);
            $t->json('works')->nullable(); // [{name, price, garage_service_id}]
            $t->json('parts')->nullable(); // [{item: "12-3", qty, unit_price}]
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('product_fitments', function (Blueprint $t) { // পার্টস কোন গাড়ির
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('brand', 80);
            $t->string('model', 120)->nullable();
            $t->unsignedSmallInteger('year_from')->nullable();
            $t->unsignedSmallInteger('year_to')->nullable();
            $t->timestamps();
            $t->index(['brand', 'model']);
        });
        Schema::create('vehicle_reminders', function (Blueprint $t) { // একই কারণে দুবার SMS নয়
            $t->id();
            $t->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 15); // service | fitness | tax | insurance
            $t->date('due_on');
            $t->timestamp('sent_at')->nullable();
            $t->unique(['vehicle_id', 'kind', 'due_on']);
        });
        Permissions::sync();
    }

    public function down(): void
    {
        foreach (['vehicle_reminders', 'product_fitments', 'garage_packages', 'garage_photos', 'garage_approvals', 'garage_parts', 'garage_works', 'garage_services', 'garage_cards', 'vehicles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
