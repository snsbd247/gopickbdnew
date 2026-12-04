<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POS Cash in / out-এর কারণ (মালিকের অনুরোধ 2026-12-04): কারণ জানলে হিসাবে (Accounting) ওঠে।
 * purpose: in = bank | owner | income, out = expense | bank | owner। পুরনো সারিতে null (হিসাবে ওঠে না)।
 * খরচ হলে একটা Expense তৈরি হয় — expense_id সেটার লিংক।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_cash_movements', function (Blueprint $t) {
            $t->string('purpose', 20)->nullable()->after('amount');
            $t->foreignId('expense_id')->nullable()->after('purpose')->constrained()->nullOnDelete();
            $t->string('reason', 191)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('pos_cash_movements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('expense_id');
            $t->dropColumn('purpose');
        });
    }
};
