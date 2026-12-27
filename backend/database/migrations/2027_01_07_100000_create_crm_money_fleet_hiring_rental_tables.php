<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** plan.md §১৪.ঠ ধাপ ৪: crm, budgets, loans, fleet, recruitment, rentals (v1.52.0) */
return new class extends Migration
{
    public function up(): void
    {
        $by = fn (Blueprint $t) => $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

        // ---------- CRM
        Schema::create('leads', function (Blueprint $t) use ($by) {
            $t->id();
            $t->string('name', 120);
            $t->string('company', 120)->nullable();
            $t->string('phone', 20)->index();
            $t->string('email', 191)->nullable();
            $t->string('address', 500)->nullable();
            $t->string('source', 20)->default('phone');
            $t->string('interest', 200)->nullable();
            $t->decimal('value', 12, 2)->default(0);
            $t->string('stage', 12)->default('new')->index();
            $t->dateTime('next_call_at')->nullable()->index();
            $t->date('reminded_on')->nullable(); // এক দিনে একবার
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $t->string('lost_reason', 200)->nullable();
            $t->text('note')->nullable();
            $t->timestamp('closed_at')->nullable();
            $by($t);
            $t->timestamps();
        });
        Schema::create('lead_notes', function (Blueprint $t) use ($by) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 10)->default('note'); // call | note | stage
            $t->string('body', 1000);
            $by($t);
            $t->timestamps();
        });

        // ---------- বাজেট
        Schema::create('budgets', function (Blueprint $t) use ($by) {
            $t->id();
            $t->date('month'); // মাসের ১ তারিখ
            $t->foreignId('account_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 14, 2);
            $t->unsignedTinyInteger('warned')->default(0); // 0 | 80 | 100
            $by($t);
            $t->timestamps();
            $t->unique(['month', 'account_id']);
        });

        // ---------- ঋণ আর মালিকের টাকা
        Schema::create('loans', function (Blueprint $t) use ($by) {
            $t->id();
            $t->string('loan_no', 20)->unique();
            $t->string('kind', 10)->default('bank');
            $t->string('lender', 160);
            $t->string('reference', 100)->nullable();
            $t->decimal('principal', 14, 2);
            $t->decimal('rate', 6, 3)->default(0); // বছরে %
            $t->string('method', 10)->default('reducing'); // reducing | flat
            $t->unsignedSmallInteger('months');
            $t->date('starts_on');
            $t->date('first_due_on');
            $t->boolean('is_opening')->default(false); // সফটওয়্যারের আগের ঋণ: principal = এখন যা বাকি
            $t->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('fee', 12, 2)->default(0);
            $t->string('note', 500)->nullable();
            $t->timestamp('closed_at')->nullable();
            $by($t);
            $t->timestamps();
        });
        Schema::create('loan_instalments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('seq');
            $t->date('due_on')->index();
            $t->decimal('principal', 14, 2);
            $t->decimal('interest', 14, 2)->default(0);
            $t->decimal('extra', 12, 2)->default(0); // জরিমানা বা চার্জ
            $t->date('paid_on')->nullable();
            $t->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedTinyInteger('reminded')->default(0); // 1 = আগে, 2 = দেরি হলে
            $t->timestamps();
            $t->unique(['loan_id', 'seq']);
        });
        Schema::create('owner_moves', function (Blueprint $t) use ($by) {
            $t->id();
            $t->string('name', 120);
            $t->string('kind', 5); // in | out
            $t->decimal('amount', 14, 2);
            $t->date('moved_on')->index();
            $t->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $t->string('note', 300)->nullable();
            $by($t);
            $t->timestamps();
        });

        // ---------- নিজেদের গাড়ি (কাস্টমারের গাড়ি `vehicles`-এ, আলাদা)
        Schema::create('fleet_vehicles', function (Blueprint $t) use ($by) {
            $t->id();
            $t->string('name', 120);
            $t->string('plate', 40)->unique();
            $t->string('kind', 20)->default('van');
            $t->string('driver', 120)->nullable();
            $t->string('driver_phone', 20)->nullable();
            $t->unsignedInteger('start_km')->default(0);
            foreach (['fitness_until', 'tax_until', 'insurance_until', 'permit_until'] as $c) {
                $t->date($c)->nullable();
            }
            $t->json('papers_warned')->nullable(); // কাগজ => কোন তারিখের জন্য জানানো হয়েছে
            $t->boolean('is_active')->default(true);
            $t->string('note', 500)->nullable();
            $by($t);
            $t->timestamps();
        });
        Schema::create('fleet_logs', function (Blueprint $t) use ($by) {
            $t->id();
            $t->foreignId('fleet_vehicle_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 10); // fuel | repair | paper | toll | other | km
            $t->date('logged_on')->index();
            $t->unsignedInteger('km')->nullable();
            $t->decimal('litres', 8, 2)->nullable();
            $t->foreignId('expense_id')->nullable()->constrained()->cascadeOnDelete(); // টাকা থাকে খরচে; খরচ মুছলে এটাও
            $t->string('note', 300)->nullable();
            $by($t);
            $t->timestamps();
        });

        // ---------- নিয়োগ
        Schema::create('job_posts', function (Blueprint $t) use ($by) {
            $t->id();
            $t->string('slug', 100)->unique();
            $t->string('title', 160);
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $t->string('employment_type', 20)->default('full_time');
            $t->string('place', 120)->nullable();
            $t->string('salary', 80)->nullable();
            $t->unsignedSmallInteger('vacancies')->default(1);
            $t->text('description');
            $t->date('closes_on')->nullable();
            $t->string('status', 10)->default('draft')->index(); // draft | open | closed
            $by($t);
            $t->timestamps();
        });
        Schema::create('job_applicants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('job_post_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('phone', 20);
            $t->string('email', 191)->nullable();
            $t->string('address', 300)->nullable();
            $t->string('experience', 100)->nullable();
            $t->decimal('expected_salary', 12, 2)->nullable();
            $t->text('about')->nullable();
            $t->string('cv', 255)->nullable(); // private storage
            $t->string('stage', 12)->default('new')->index();
            $t->dateTime('interview_at')->nullable();
            $t->string('interview_place', 200)->nullable();
            $t->text('staff_note')->nullable();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['job_post_id', 'phone']);
        });

        // ---------- ভাড়া
        Schema::create('rental_items', function (Blueprint $t) use ($by) {
            $t->id();
            $t->string('name', 160);
            $t->string('code', 40)->nullable()->unique();
            $t->unsignedInteger('qty')->default(1); // একই রকম কয়টা আছে
            $t->decimal('day_price', 12, 2)->default(0);
            $t->decimal('hour_price', 12, 2)->default(0);
            $t->decimal('deposit', 12, 2)->default(0); // একটার জামানত
            $t->boolean('is_active')->default(true);
            $t->string('note', 300)->nullable();
            $by($t);
            $t->timestamps();
        });
        Schema::create('rentals', function (Blueprint $t) use ($by) {
            $t->id();
            $t->string('rental_no', 20)->unique();
            $t->foreignId('customer_id')->constrained()->restrictOnDelete();
            $t->dateTime('starts_at')->index();
            $t->dateTime('ends_at')->index();
            $t->string('unit', 5)->default('day'); // day | hour
            $t->unsignedInteger('units');
            $t->string('status', 10)->default('booked')->index(); // booked | out | returned | cancelled
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('amount', 12, 2); // ছাড়ের পরে ভাড়া
            $t->decimal('deposit', 12, 2)->default(0); // যা নেয়ার কথা
            $t->decimal('deposit_paid', 12, 2)->default(0);
            $t->string('deposit_method', 20)->nullable();
            $t->decimal('deposit_back', 12, 2)->nullable(); // হাতে ফেরত দেয়া
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete(); // ভাড়ার বিল
            $t->foreignId('extra_order_id')->nullable()->constrained('orders')->nullOnDelete(); // দেরি আর ক্ষতির বিল
            $t->string('note', 500)->nullable();
            $t->dateTime('out_at')->nullable();
            $t->dateTime('returned_at')->nullable();
            $t->boolean('reminded')->default(false); // সময়মতো না ফেরার সতর্কতা একবার
            $by($t);
            $t->timestamps();
        });
        Schema::create('rental_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rental_id')->constrained()->cascadeOnDelete();
            $t->foreignId('rental_item_id')->constrained()->restrictOnDelete();
            $t->string('name', 160);
            $t->unsignedInteger('qty');
            $t->decimal('price', 12, 2); // একটার এক দিন/ঘণ্টা
        });
        Permissions::sync();
    }

    public function down(): void
    {
        foreach (['rental_lines', 'rentals', 'rental_items', 'job_applicants', 'job_posts', 'fleet_logs', 'fleet_vehicles', 'owner_moves', 'loan_instalments', 'loans', 'budgets', 'lead_notes', 'leads'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
