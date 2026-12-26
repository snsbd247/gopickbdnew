<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** v1.47.0 (plan.md §১৪.ট-১০/১১/১২): শিফট রোস্টার, বিক্রির কমিশন, লেটে কাটা, বেতন বৃদ্ধির ইতিহাস */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->time('start_time');
            $table->time('end_time');                                  // শুরুর আগে হলে = পরদিন (রাতের শিফট)
            $table->unsignedSmallInteger('late_grace')->default(15);   // এত মিনিট পরে এলে Late
            $table->unsignedSmallInteger('early_grace')->default(0);   // এত মিনিটের বেশি আগে গেলে Early out
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shift_rosters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('shift_id')->nullable()->constrained()->restrictOnDelete(); // null = Off
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
            $table->index('date');
        });

        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('type', 10)->default('percent');            // percent / target
            $table->decimal('percent', 6, 2)->default(0);
            $table->json('steps')->nullable();                         // [{from, amount}] — সবচেয়ে উঁচু যে ধাপ ছোঁয়া হয়েছে শুধু সেটা
            $table->json('sources')->nullable();                       // null = pos + store + field
            $table->json('employee_ids')->nullable();                  // null = লগইন যুক্ত সব কর্মী
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('salary_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('changed_on');
            $table->decimal('old_basic', 12, 2);
            $table->decimal('new_basic', 12, 2);
            $table->decimal('old_gross', 12, 2);
            $table->decimal('new_gross', 12, 2);
            $table->string('reason', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'changed_on']);
        });

        Schema::table('payslips', function (Blueprint $table) {
            $table->decimal('commission', 12, 2)->default(0)->after('bonus_note');
            $table->string('commission_note', 200)->nullable()->after('commission');
            $table->unsignedSmallInteger('late_count')->default(0)->after('absence_deduction');
            $table->decimal('late_deduction', 12, 2)->default(0)->after('late_count');
        });

        \App\Support\Permissions::sync();
    }

    public function down(): void
    {
        Schema::table('payslips', fn (Blueprint $table) => $table->dropColumn(['commission', 'commission_note', 'late_count', 'late_deduction']));
        Schema::dropIfExists('salary_changes');
        Schema::dropIfExists('commission_rules');
        Schema::dropIfExists('shift_rosters');
        Schema::dropIfExists('shifts');
    }
};
