<?php

namespace App\Sync;

use App\Models\Branch;
use App\Models\ExpenseCategory;
use App\Models\SyncDevice;
use App\Services\Accounting\ChartOfAccounts;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** মূল সাইটের দিক: সিংক চালু করা, শাখার কম্পিউটার যোগ, PC-র আগে দরকারি হিসাব তৈরি */
class Cloud
{
    /** প্রথম PC যোগের সময়: এই সাইট "cloud" — তখন থেকে ID ভাগ আর পরিবর্তনের নোট */
    public static function enable(): void
    {
        if (Node::isCloud()) {
            return;
        }
        if (Node::isLocal()) {
            throw new \RuntimeException('This is a branch computer.');
        }
        Node::save(['role' => 'cloud', 'slot' => Node::CLOUD_SLOT, 'enabled_at' => now()->toIso8601String()]);
        DB::statement((string) Node::initSql());
    }

    public static function addDevice(string $name, int $branchId, ?int $by = null): array
    {
        $b = Branch::findOrFail($branchId);
        if ($b->is_head_office) {
            throw new \RuntimeException('The head office works on this main site — add computers for the other branches.');
        }
        if (SyncDevice::where('branch_id', $branchId)->where('is_active', true)->exists()) {
            throw new \RuntimeException("Branch {$b->name} already has a computer. Revoke it first to add a new one.");
        }
        self::enable();
        self::prepare($branchId);
        $d = SyncDevice::create(['name' => $name, 'branch_id' => $branchId, 'slot' => SyncDevice::freeSlot(), 'is_active' => true, 'created_by' => $by]);

        return [$d, $d->newPairCode()];
    }

    /**
     * শাখার PC নিজে "হিসাবের খাত" বানাতে পারে না (মাস্টার ডেটা) — তাই আগেই এখানে:
     * ডিফল্ট চার্ট, শাখার ক্যাশ, প্রতিটা খরচের ক্যাটাগরির হিসাব।
     */
    public static function prepare(?int $branchId = null): void
    {
        $coa = app(ChartOfAccounts::class);
        $coa->ensure();
        $branches = $branchId ? [$branchId] : SyncDevice::where('is_active', true)->pluck('branch_id')->all();
        foreach ($branches as $b) {
            $coa->cashFor((int) $b);
        }
        $sig = ExpenseCategory::count().':'.ExpenseCategory::max('id');
        if ($branchId || Cache::get('sync.expcat') !== $sig) {
            foreach (ExpenseCategory::all() as $c) {
                $coa->forExpenseCategory($c);
            }
            Cache::put('sync.expcat', $sig, now()->addDay());
        }
    }

    public static function revoke(SyncDevice $d): void
    {
        $d->forceFill(['is_active' => false, 'token_hash' => null, 'pair_code_hash' => null])->save();
        Capture::flush();
    }
}
