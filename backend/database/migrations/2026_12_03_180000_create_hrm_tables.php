<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ফেজ ১৪ — HRM: কর্মী, হাজিরা, ছুটি, ছুটির দিন, অগ্রিম/লোন, মাসিক বেতন (payroll) ও payslip।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('designations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code', 20)->unique();
            $table->string('name', 120);
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('nid', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('photo')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // অ্যাডমিন লগইন (নিজে চেক-ইন/ছুটি)
            $table->date('joining_date');
            $table->enum('employment_type', ['full_time', 'part_time', 'contract'])->default('full_time');
            $table->enum('status', ['active', 'resigned', 'terminated'])->default('active')->index();
            $table->date('exit_date')->nullable();
            // বেতনের কাঠামো (মাসিক)
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('house_rent', 12, 2)->default(0);
            $table->decimal('medical', 12, 2)->default(0);
            $table->decimal('conveyance', 12, 2)->default(0);
            $table->decimal('other_allowance', 12, 2)->default(0);
            $table->enum('salary_method', ['cash', 'bkash', 'bank'])->default('cash');
            $table->string('salary_account', 60)->nullable();     // বিকাশ নম্বর বা ব্যাংক অ্যাকাউন্ট
            $table->string('emergency_contact', 120)->nullable();
            $table->json('documents')->nullable();                 // আপলোড করা কাগজ (NID কপি, চুক্তি …)
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 120);
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->unsignedSmallInteger('days_per_year')->default(0);
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->decimal('days', 5, 1);
            $table->text('reason')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date')->index();
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();
            $table->enum('status', ['present', 'late', 'half_day', 'absent', 'leave', 'holiday'])->default('present');
            $table->enum('source', ['manual', 'import', 'self'])->default('manual');
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
        });

        Schema::create('salary_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('given_on');
            $table->decimal('amount', 12, 2);
            $table->decimal('installment', 12, 2);                 // প্রতি মাসে বেতন থেকে কাটা
            $table->decimal('remaining', 12, 2);
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('note')->nullable();
            $table->enum('status', ['open', 'closed'])->default('open')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->string('month', 7)->unique();                  // YYYY-MM
            $table->enum('status', ['draft', 'approved', 'paid'])->default('draft');
            $table->unsignedSmallInteger('working_days')->default(0);
            $table->decimal('total_net', 14, 2)->default(0);
            $table->foreignId('paid_from_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->decimal('basic', 12, 2)->default(0);
            $table->decimal('allowances', 12, 2)->default(0);
            $table->unsignedSmallInteger('working_days')->default(0);
            $table->decimal('present_days', 5, 1)->default(0);
            $table->decimal('paid_leave_days', 5, 1)->default(0);
            $table->decimal('absent_days', 5, 1)->default(0);
            $table->decimal('overtime_hours', 6, 2)->default(0);
            $table->decimal('overtime_amount', 12, 2)->default(0);
            $table->decimal('bonus', 12, 2)->default(0);
            $table->decimal('absence_deduction', 12, 2)->default(0);
            $table->decimal('advance_deduction', 12, 2)->default(0);
            $table->decimal('other_deduction', 12, 2)->default(0);
            $table->decimal('gross', 12, 2)->default(0);
            $table->decimal('net', 12, 2)->default(0);
            $table->string('note')->nullable();
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        // ডিফল্ট ছুটির ধরন (বাংলাদেশ শ্রম আইনের সাধারণ)
        DB::table('leave_types')->insert([
            ['name' => 'Casual leave', 'days_per_year' => 10, 'is_paid' => true, 'is_active' => true],
            ['name' => 'Sick leave', 'days_per_year' => 14, 'is_paid' => true, 'is_active' => true],
            ['name' => 'Annual leave', 'days_per_year' => 0, 'is_paid' => true, 'is_active' => true],
            ['name' => 'Unpaid leave', 'days_per_year' => 0, 'is_paid' => false, 'is_active' => true],
        ]);
    }

    public function down(): void
    {
        foreach (['payslips', 'payroll_runs', 'salary_advances', 'attendances', 'leave_requests', 'leave_types', 'holidays', 'employees', 'designations', 'departments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
