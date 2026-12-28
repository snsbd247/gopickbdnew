<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\Purchase;
use App\Models\Shipment;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** হিসাবের রিপোর্ট (ফেজ ১০): Ledger, Cash book, Trial balance, P&L, Balance sheet, Aging */
class AccountingReports
{
    public function __construct(private Ledger $ledger, private ChartOfAccounts $coa) {}

    /** অর্থবছর (জুলাই–জুন): তারিখটা যে বছরে পড়ে তার শুরু */
    public static function fiscalYearStart(CarbonInterface|string|null $date = null): Carbon
    {
        $d = Carbon::parse($date ?? now());
        $startMonth = (int) (app(\App\Services\Settings\SettingsRepository::class)->get('accounting.fy_start_month', 7) ?: 7);
        $start = $d->copy()->month($startMonth)->startOfMonth();

        return $start->gt($d) ? $start->subYear() : $start;
    }

    /**
     * @return array{opening: float, rows: Collection, closing: float, debit: float, credit: float}
     */
    public function ledger(Account $a, string $from, string $to): array
    {
        $opening = $this->ledger->balance($a, Carbon::parse($from)->subDay());
        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.account_id', $a->id)->whereBetween('e.entry_date', [$from, $to])
            ->when(\App\Support\Branches::filterIds() !== null, fn ($q) => $q->whereIn('e.branch_id', \App\Support\Branches::filterIds()))
            ->orderBy('e.entry_date')->orderBy('e.id')
            ->get(['e.id', 'e.entry_no', 'e.entry_date', 'e.type', 'e.narration', 'l.memo', 'l.debit', 'l.credit']);
        $bal = $opening;
        $rows = $rows->map(function ($r) use (&$bal, $a) {
            $bal += $a->isDebitNature() ? $r->debit - $r->credit : $r->credit - $r->debit;
            $r->balance = round($bal, 2);

            return $r;
        });

        return ['opening' => $opening, 'rows' => $rows, 'closing' => round($bal, 2),
            'debit' => round((float) $rows->sum('debit'), 2), 'credit' => round((float) $rows->sum('credit'), 2)];
    }

    /** @return array{rows: Collection, debit: float, credit: float} */
    public function trialBalance(string $asOf): array
    {
        $t = $this->ledger->totals($asOf);
        $rows = Account::where('is_group', false)->orderBy('code')->get()->map(function (Account $a) use ($t) {
            $net = ($t[$a->id]['d'] ?? 0) - ($t[$a->id]['c'] ?? 0);

            return (object) ['account' => $a, 'debit' => $net > 0 ? round($net, 2) : 0.0, 'credit' => $net < 0 ? round(-$net, 2) : 0.0];
        })->filter(fn ($r) => $r->debit != 0 || $r->credit != 0)->values();

        return ['rows' => $rows, 'debit' => round($rows->sum('debit'), 2), 'credit' => round($rows->sum('credit'), 2)];
    }

    /** @return array{income: Collection, cogs: Collection, expenses: Collection, total_income: float, total_cogs: float, gross: float, total_expenses: float, net: float} */
    public function profitLoss(string $from, string $to): array
    {
        $t = $this->ledger->totals($to, $from, withClosing: false); // বন্ধ করা বছরের লাভ-ক্ষতি যেন শূন্য না দেখায়
        $cogsGroup = $this->coa->get('grp_cogs')->id;
        $accounts = Account::where('is_group', false)->whereIn('type', ['income', 'expense'])->orderBy('code')->get();
        $row = fn (Account $a) => (object) ['account' => $a, 'amount' => Ledger::natural($a, $t)];
        $income = $accounts->where('type', 'income')->map($row)->filter(fn ($r) => $r->amount != 0)->values();
        $cogs = $accounts->where('type', 'expense')->where('parent_id', $cogsGroup)->map($row)->filter(fn ($r) => $r->amount != 0)->values();
        $exp = $accounts->where('type', 'expense')->where('parent_id', '!=', $cogsGroup)->map($row)->filter(fn ($r) => $r->amount != 0)->values();
        $ti = round($income->sum('amount'), 2);
        $tc = round($cogs->sum('amount'), 2);
        $te = round($exp->sum('amount'), 2);

        return ['income' => $income, 'cogs' => $cogs, 'expenses' => $exp, 'total_income' => $ti, 'total_cogs' => $tc,
            'gross' => round($ti - $tc, 2), 'total_expenses' => $te, 'net' => round($ti - $tc - $te, 2)];
    }

    /** @return array{assets: Collection, liabilities: Collection, equity: Collection, total_assets: float, total_liabilities: float, total_equity: float, earnings: float} */
    public function balanceSheet(string $asOf): array
    {
        $t = $this->ledger->totals($asOf);
        $accounts = Account::where('is_group', false)->orderBy('code')->get();
        $row = fn (Account $a) => (object) ['account' => $a, 'amount' => Ledger::natural($a, $t)];
        $pick = fn (string $type) => $accounts->where('type', $type)->map($row)->filter(fn ($r) => $r->amount != 0)->values();
        // এখনো ক্লোজ না হওয়া লাভ/ক্ষতি (আয় − খরচ)
        $earnings = round($accounts->where('type', 'income')->sum(fn ($a) => Ledger::natural($a, $t))
            - $accounts->where('type', 'expense')->sum(fn ($a) => Ledger::natural($a, $t)), 2);
        $assets = $pick('asset');
        $liab = $pick('liability');
        $equity = $pick('equity');

        return ['assets' => $assets, 'liabilities' => $liab, 'equity' => $equity, 'earnings' => $earnings,
            'total_assets' => round($assets->sum('amount'), 2), 'total_liabilities' => round($liab->sum('amount'), 2),
            'total_equity' => round($equity->sum('amount') + $earnings, 2)];
    }

    public const BUCKETS = ['0–30 days', '31–60 days', '61–90 days', '90+ days'];

    private static function bucket(?CarbonInterface $d): int
    {
        $days = $d ? (int) $d->diffInDays(now()) : 0;

        return match (true) { $days <= 30 => 0, $days <= 60 => 1, $days <= 90 => 2, default => 3 };
    }

    /** সাপ্লায়ারের কাছে দেনা — Received পারচেজের বাকি, কত দিনের পুরোনো */
    public function payableAging(): Collection
    {
        // বাকিতে কেনা সম্পদও দেনা (মডিউল fixed_assets, v1.46.0)
        $assets = \App\Models\FixedAsset::with('supplier')->where('bought_with', \App\Models\FixedAsset::SUPPLIER)->whereRaw('cost - supplier_paid > 0.009')->get();

        return Purchase::with('supplier')->where('status', Purchase::RECEIVED)->whereRaw(Purchase::DUE_SQL.' > 0.009')->get()->toBase()->concat($assets)
            ->groupBy('supplier_id')->map(function ($ps) {
                $b = [0.0, 0.0, 0.0, 0.0];
                foreach ($ps as $p) {
                    $b[self::bucket($p->received_at ?? $p->purchase_date)] += $p->due();
                }

                return (object) ['name' => $ps->first()->supplier?->name ?? '—', 'buckets' => array_map(fn ($v) => round($v, 2), $b), 'total' => round(array_sum($b), 2)];
            })->sortByDesc('total')->values();
    }

    /** কুরিয়ারের কাছে পাওনা COD — ডেলিভারি হয়েছে কিন্তু টাকা আসেনি */
    public function receivableAging(): Collection
    {
        return Shipment::with('order')->where('cod_settled', false)->where('cod_amount', '>', 0)
            ->whereHas('order', fn ($q) => $q->whereIn('status', ['delivered', 'partial_delivered']))->get()
            ->groupBy(fn ($s) => $s->courier_name ?: $s->courier)->map(function ($ss, $courier) {
                $b = [0.0, 0.0, 0.0, 0.0];
                foreach ($ss as $s) {
                    $b[self::bucket($s->order?->delivered_at)] += (float) $s->cod_amount;
                }

                return (object) ['name' => ucfirst((string) $courier), 'buckets' => array_map(fn ($v) => round($v, 2), $b), 'total' => round(array_sum($b), 2), 'count' => $ss->count()];
            })->sortByDesc('total')->values();
    }

    /**
     * বছর ক্লোজিং: আয় আর খরচের হিসাব শূন্য করে লাভ/ক্ষতি Retained earnings-এ, তারপর বই লক।
     */
    public function closeYear(string $yearEnd): ?\App\Models\JournalEntry
    {
        $end = Carbon::parse($yearEnd)->endOfDay();
        $t = \App\Support\Branches::withoutFilter(fn () => $this->ledger->totals($end)); // ক্লোজিং সব শাখা মিলিয়ে
        $lines = [];
        $net = 0.0;
        foreach (Account::where('is_group', false)->whereIn('type', ['income', 'expense'])->get() as $a) {
            $d = ($t[$a->id]['d'] ?? 0) - ($t[$a->id]['c'] ?? 0); // ডেবিট-ব্যালেন্স
            if (abs($d) < 0.005) {
                continue;
            }
            $lines[] = ['account' => $a, 'debit' => $d < 0 ? -$d : 0, 'credit' => $d > 0 ? $d : 0];
            $net += $d; // খরচ (+) − আয় (−)
        }
        $entry = null;
        if ($lines) {
            $lines[] = ['account' => $this->coa->get('retained_earnings'), 'debit' => $net > 0 ? $net : 0, 'credit' => $net < 0 ? -$net : 0, 'memo' => $net < 0 ? 'Profit for the year' : 'Loss for the year'];
            $entry = $this->ledger->post($end, $lines, ['type' => 'closing', 'narration' => 'Year closing — '.$end->toDateString()]);
        }
        app(\App\Services\Settings\SettingsRepository::class)->set(Ledger::LOCK_KEY, $end->toDateString());

        return $entry;
    }
}
