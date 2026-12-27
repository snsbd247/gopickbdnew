<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\ExpenseCategory;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ডিফল্ট Chart of Accounts (বাংলাদেশি অনলাইন দোকানের মতো) — ফেজ ১০।
 * `ensure()` বারবার চালানো নিরাপদ: যা নেই শুধু তা বানায়, অ্যাডমিনের বদলানো নাম ছোঁয় না।
 */
class ChartOfAccounts
{
    /** [code, name, type, system_key, parent_code, is_group, is_cash_bank] */
    public const DEFAULTS = [
        ['1000', 'Assets', 'asset', 'grp_assets', null, true, false],
        ['1010', 'Cash in hand', 'asset', 'cash', '1000', false, true],
        ['1020', 'bKash', 'asset', 'bkash', '1000', false, true],
        ['1030', 'Bank', 'asset', 'bank', '1000', false, true],
        ['1040', 'Nagad', 'asset', 'nagad', '1000', false, true],
        ['1100', 'Courier receivable (COD)', 'asset', 'courier_receivable', '1000', false, false],
        ['1110', 'Customer receivable', 'asset', 'customer_receivable', '1000', false, false],
        ['1200', 'Inventory', 'asset', 'inventory', '1000', false, false],
        ['1300', 'Staff advances & loans', 'asset', 'staff_advance', '1000', false, false],
        // Fixed assets (v1.46.0): অবচয় জমে আলাদা হিসাবে (ক্রেডিট ব্যালান্স — balance sheet-এ সম্পদ থেকে বাদ)
        ['1500', 'Fixed assets', 'asset', 'fixed_assets', '1000', false, false],
        ['1510', 'Accumulated depreciation', 'asset', 'accumulated_depreciation', '1000', false, false],
        ['2000', 'Liabilities', 'liability', 'grp_liabilities', null, true, false],
        ['2010', 'Supplier payable', 'liability', 'supplier_payable', '2000', false, false],
        ['2020', 'Customer advances (prepaid orders)', 'liability', 'customer_advance', '2000', false, false],
        ['2030', 'VAT payable', 'liability', 'vat_payable', '2000', false, false],
        ['2040', 'Salaries payable', 'liability', 'salary_payable', '2000', false, false],
        ['2050', 'Customer wallet (store credit)', 'liability', 'wallet_liability', '2000', false, false],
        ['2060', 'Vendor payable', 'liability', 'vendor_payable', '2000', false, false],
        ['2070', 'Gift cards sold (not used yet)', 'liability', 'gift_card_liability', '2000', false, false],
        ['2080', 'Affiliate commission payable', 'liability', 'affiliate_payable', '2000', false, false],
        ['2090', 'Loans payable', 'liability', 'loans_payable', '2000', false, false], // মডিউল loans, v1.52.0
        ['2100', 'Rental deposits (to give back)', 'liability', 'rental_deposit', '2000', false, false], // মডিউল rentals
        ['3000', 'Equity', 'equity', 'grp_equity', null, true, false],
        ['3010', "Owner's capital", 'equity', 'capital', '3000', false, false],
        ['3020', 'Opening balance equity', 'equity', 'opening_equity', '3000', false, false],
        ['3030', 'Retained earnings', 'equity', 'retained_earnings', '3000', false, false],
        ['3040', "Owner's drawings", 'equity', 'drawings', '3000', false, false],
        ['4000', 'Income', 'income', 'grp_income', null, true, false],
        ['4010', 'Product sales', 'income', 'sales', '4000', false, false],
        ['4020', 'Delivery charge income', 'income', 'delivery_income', '4000', false, false],
        ['4030', 'Sales discount', 'income', 'sales_discount', '4000', false, false],
        ['4040', 'Sales returns', 'income', 'sales_returns', '4000', false, false],
        ['4050', 'Repair income', 'income', 'repair_income', '4000', false, false], // মডিউল repairs, v1.45.0
        ['4060', 'Bank interest', 'income', 'bank_interest', '4000', false, false], // bank_recon, v1.46.0
        ['4070', 'Gain on asset sale', 'income', 'asset_gain', '4000', false, false],
        ['4055', 'Service income', 'income', 'service_income', '4000', false, false], // পণ্য ছাড়া বিল: contract, membership, rental (v1.50.0)
        ['4090', 'Other income', 'income', 'other_income', '4000', false, false],
        ['5000', 'Cost of goods sold', 'expense', 'grp_cogs', null, true, false],
        ['5010', 'Cost of goods sold', 'expense', 'cogs', '5000', false, false],
        ['5020', 'Inventory adjustment', 'expense', 'inventory_adjustment', '5000', false, false],
        ['5030', 'Damage & write-off', 'expense', 'damage_loss', '5000', false, false],
        ['5040', "Vendors' share of sales", 'expense', 'vendor_cost', '5000', false, false],
        ['6000', 'Operating expenses', 'expense', 'grp_expenses', null, true, false],
        ['6010', 'Courier & delivery charges', 'expense', 'courier_fees', '6000', false, false],
        ['6020', 'Payment gateway charges', 'expense', 'gateway_fees', '6000', false, false],
        ['6030', 'Salaries & wages', 'expense', 'salaries', '6000', false, false],
        ['6040', 'Cashback & rewards', 'expense', 'cashback', '6000', false, false],
        // POS শিফট বন্ধে ড্রয়ারের টাকা কম/বেশি (plan.md §১৪.খ) — 2026-12-04
        ['6050', 'Cash over / short', 'expense', 'cash_over_short', '6000', false, false],
        // Affiliate / reseller কমিশন (মডিউল affiliate, v1.44.0)
        ['6060', 'Affiliate commission', 'expense', 'affiliate_commission', '6000', false, false],
        ['6070', 'Bank charges', 'expense', 'bank_charges', '6000', false, false],
        ['6080', 'Depreciation', 'expense', 'depreciation', '6000', false, false],
        ['6090', 'Loss on asset sale or write-off', 'expense', 'asset_loss', '6000', false, false],
        ['6100', 'Loan interest', 'expense', 'loan_interest', '6000', false, false],
    ];

    /**
     * খরচের ক্যাটাগরির নাম আগে থেকে থাকা সিস্টেম হিসাবের সাথে মিললে নতুন হিসাব নয় (2026-12-04):
     * আগে "Courier & Delivery" ক্যাটাগরি "Courier & delivery charges"-এর পাশে আলাদা হিসাব খুলত।
     */
    public const EXPENSE_ALIASES = [
        'courier_fees' => ['courier', 'delivery'],
        'salaries' => ['salary', 'salaries', 'wage', 'wages'],
        'gateway_fees' => ['gateway', 'payment charge'],
        'cashback' => ['cashback', 'reward'],
    ];

    public function aliasFor(string $categoryName): ?string
    {
        $n = mb_strtolower($categoryName);
        foreach (self::EXPENSE_ALIASES as $key => $words) {
            foreach ($words as $w) {
                if (preg_match('/\b'.preg_quote($w, '/').'\b/u', $n)) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * আগে খোলা ডুপ্লিকেট খরচের হিসাবের ব্যালেন্স সিস্টেম হিসাবে সরানো — পোস্ট করা এন্ট্রি বদলায় না,
     * নতুন reclassification ভাউচার (Dr সিস্টেম হিসাব / Cr ডুপ্লিকেট)। ফেরত দেয়: কয়টা মেলানো হলো।
     */
    public function mergeDuplicateExpenseAccounts(Ledger $ledger): int
    {
        $done = 0;
        foreach (Account::where('system_key', 'like', 'expcat:%')->get() as $dup) {
            $cat = ExpenseCategory::find((int) substr($dup->system_key, 7));
            $key = $cat ? $this->aliasFor($cat->name) : null;
            if (! $key) {
                continue;
            }
            $target = $this->get($key);
            $bal = round((float) DB::table('journal_lines')->where('account_id', $dup->id)->sum(DB::raw('debit - credit')), 2);
            if ($bal != 0.0) {
                $ledger->post(now(), [
                    ['account' => $target, 'debit' => max($bal, 0), 'credit' => max(-$bal, 0), 'memo' => 'Merged from '.$dup->code],
                    ['account' => $dup, 'debit' => max(-$bal, 0), 'credit' => max($bal, 0)],
                ], ['type' => 'journal', 'narration' => 'Reclassify: "'.$dup->name.'" is the same as "'.$target->name.'"']);
            }
            $dup->update(['description' => 'Same as '.$target->code.' '.$target->name.' — new entries go there.']);
            $done++;
        }

        return $done;
    }

    public function ensure(): void
    {
        $keys = array_column(self::DEFAULTS, 3);
        if (Account::whereIn('system_key', $keys)->count() === count($keys)) {
            return; // সব আছে — এক কুয়েরিতেই ফেরত
        }
        DB::transaction(function () {
            foreach (self::DEFAULTS as [$code, $name, $type, $key, $parent, $group, $cash]) {
                if (Account::where('system_key', $key)->exists()) {
                    continue;
                }
                $code = Account::where('code', $code)->exists() ? $this->freeCode($code) : $code;
                Account::create([
                    'code' => $code, 'name' => $name, 'type' => $type, 'system_key' => $key,
                    'parent_id' => $parent ? Account::where('code', $parent)->value('id') : null,
                    'is_group' => $group, 'is_cash_bank' => $cash,
                ]);
            }
        });
    }

    /** system_key দিয়ে হিসাব (না থাকলে ডিফল্ট চার্ট বানিয়ে নেয়) */
    public function get(string $key): Account
    {
        $a = Account::where('system_key', $key)->first();
        if (! $a) {
            $this->ensure();
            $a = Account::where('system_key', $key)->first();
        }
        if (! $a) {
            throw new RuntimeException("Account [{$key}] is missing from the chart of accounts.");
        }

        return $a;
    }

    /** খরচের ক্যাটাগরির নিজস্ব হিসাব (Operating expenses-এর নিচে; প্রথমবার লাগলে বানায়) */
    public function forExpenseCategory(ExpenseCategory $c): Account
    {
        // "Courier & Delivery", "Salary" … → আগের সিস্টেম হিসাব (ডুপ্লিকেট নয়)
        if ($alias = $this->aliasFor((string) $c->name)) {
            return $this->get($alias);
        }
        $key = 'expcat:'.$c->id;
        if ($a = Account::where('system_key', $key)->first()) {
            return $a;
        }
        $parent = $this->get('grp_expenses');

        return Account::create([
            'code' => $this->freeCode('6100'), 'name' => $c->name, 'type' => 'expense',
            'system_key' => $key, 'parent_id' => $parent->id,
        ]);
    }

    /**
     * শাখার ক্যাশ (Multi-branch): "Cash – Mirpur"; Head office বা মডিউল বন্ধ → মূল Cash in hand।
     */
    public function cashFor(?int $branchId): Account
    {
        if ($branchId && \App\Support\Branches::enabled()) {
            $b = \App\Models\Branch::find($branchId);
            if ($b && ! $b->is_head_office) {
                if ($b->cash_account_id && ($a = Account::find($b->cash_account_id))) {
                    return $a;
                }
                $cash = $this->get('cash');
                $a = Account::create([
                    'code' => $this->freeCode('1011'), 'name' => 'Cash – '.$b->name, 'type' => 'asset',
                    'system_key' => 'branch_cash:'.$b->id, 'parent_id' => $cash->parent_id, 'is_cash_bank' => true,
                ]);
                $b->forceFill(['cash_account_id' => $a->id])->saveQuietly();

                return $a;
            }
        }

        return $this->get('cash');
    }

    /** পেমেন্টের ধরন → ক্যাশ/বিকাশ/ব্যাংক হিসাব (নগদ হলে শাখার ক্যাশ) */
    public function forMethod(?string $method, ?int $branchId = null): Account
    {
        if (! in_array($method, ['bkash', 'nagad', 'bank', 'card', 'cheque'], true)) {
            return $this->cashFor($branchId);
        }

        return $this->get(match ($method) {
            'bkash' => 'bkash',
            'nagad' => 'nagad',
            'bank', 'card', 'cheque' => 'bank',
            default => 'cash',
        });
    }

    public function freeCode(string $start): string
    {
        $n = (int) $start;
        while (Account::where('code', (string) $n)->exists()) {
            $n++;
        }

        return (string) $n;
    }
}
