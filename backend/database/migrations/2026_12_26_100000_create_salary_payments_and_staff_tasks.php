<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v1.43.0 (মালিক 2026-12-26): প্রতি স্টাফকে আলাদা/আংশিক বেতন, উৎসব বোনাস, অটো ওভারটাইম, স্টাফের কাজ (Tasks)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->decimal('paid_amount', 12, 2)->default(0)->after('net');
            $table->dateTime('paid_at')->nullable()->after('paid_amount');   // পুরো টাকা দেয়া শেষ হওয়ার সময়
            $table->string('bonus_note', 120)->nullable()->after('bonus');   // যেমন "Eid-ul-Fitr bonus 50%"
        });

        Schema::create('salary_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->string('method', 20)->default('cash');                  // cash / bkash / bank
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('reference', 100)->nullable();                    // বিকাশ TrxID / চেক নম্বর
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'paid_on']);
        });

        Schema::create('staff_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();   // কাকে দেয়া
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 10)->default('normal');                    // low / normal / high
            $table->string('status', 20)->default('todo');                        // todo / in_progress / done / cancelled
            $table->date('due_date')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->json('attachments')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('staff_task_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                 // created / status / comment / reassigned / edited
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('body')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // আগে "Mark as paid" করা মাসগুলো: প্রতিটা স্লিপ পুরো পরিশোধিত, প্রোফাইলে ইতিহাস দেখাতে পেমেন্টের সারি
        $runs = DB::table('payroll_runs')->where('status', 'paid')->get();
        foreach ($runs as $run) {
            $when = $run->paid_at ?? $run->updated_at ?? now();
            foreach (DB::table('payslips')->where('payroll_run_id', $run->id)->get() as $p) {
                DB::table('payslips')->where('id', $p->id)->update(['paid_amount' => $p->net, 'paid_at' => $when]);
                if ((float) $p->net > 0) {
                    DB::table('salary_payments')->insert([
                        'payslip_id' => $p->id, 'employee_id' => $p->employee_id, 'amount' => $p->net,
                        'paid_on' => substr((string) $when, 0, 10),
                        'method' => DB::table('employees')->where('id', $p->employee_id)->value('salary_method') ?: 'cash',
                        'account_id' => $run->paid_from_account_id, 'note' => 'Paid with the whole payroll',
                        'created_at' => $when, 'updated_at' => $when,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_task_events');
        Schema::dropIfExists('staff_tasks');
        Schema::dropIfExists('salary_payments');
        Schema::table('payslips', function (Blueprint $table) {
            $table->dropColumn(['paid_amount', 'paid_at', 'bonus_note']);
        });
    }
};
