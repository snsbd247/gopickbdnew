<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bank reconciliation (মডিউল bank_recon, plan.md §১৪.ট-৯): ব্যাংকের স্টেটমেন্ট বনাম খাতা */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained()->cascadeOnDelete();
            $t->date('date_from');
            $t->date('date_to');
            $t->decimal('closing_balance', 14, 2)->nullable();
            $t->string('file_name', 191)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('bank_statement_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained()->cascadeOnDelete();
            $t->date('line_date');
            $t->string('description', 500)->nullable();
            $t->decimal('amount', 14, 2);               // + = টাকা ঢুকেছে, − = বেরিয়েছে
            $t->index(['account_id', 'line_date']);
        });
        // এক স্টেটমেন্ট লাইন ↔ খাতার এক বা একাধিক লাইন; খাতার লাইন মুছলে মিলও যায়
        Schema::create('bank_line_matches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bank_statement_line_id')->constrained()->cascadeOnDelete();
            $t->foreignId('journal_line_id')->unique()->constrained()->cascadeOnDelete();
            $t->boolean('is_auto')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_line_matches');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
    }
};
