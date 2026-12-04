<?php

use App\Models\Account;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use Illuminate\Database\Migrations\Migration;

/**
 * চার্ট অফ অ্যাকাউন্টস ঠিক করা (মালিক 2026-12-04):
 * - নতুন সিস্টেম হিসাব "Cash over / short" (POS শিফটের ড্রয়ারের পার্থক্য)।
 * - "Courier & Delivery", "Salary" … ক্যাটাগরির আলাদা খোলা ডুপ্লিকেট হিসাবের ব্যালেন্স
 *   আসল সিস্টেম হিসাবে reclassification ভাউচারে সরানো (আগের এন্ট্রি বদলায় না)।
 * Accounting কখনো চালু না হলে (হিসাব নেই) কিছু করে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Account::query()->exists()) {
            return;
        }
        $coa = app(ChartOfAccounts::class);
        $coa->ensure();
        $coa->mergeDuplicateExpenseAccounts(app(Ledger::class));
    }

    public function down(): void
    {
        // হিসাবের ভাউচার মুছে ফেলা হয় না — দরকার হলে Vouchers থেকে উল্টো এন্ট্রি দিন
    }
};
