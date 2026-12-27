<?php

namespace App\Services\Budget;

use App\Filament\Pages\BudgetPage;
use App\Models\Account;
use App\Models\Budget;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Support\Modules;
use App\Support\StaffBell;
use App\Sync\Node;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** মাস আর খাত ধরে খরচের সীমা, আসল খরচ আসে খাতা থেকে (মডিউল budgets, plan.md §১৪.ঠ ১৬) */
class Budgets
{
    public const MODULE = 'budgets';

    public function __construct(private ChartOfAccounts $coa) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && AutoPoster::on() && ! Node::isLocal();
    }

    public static function month(CarbonInterface|string $m): CarbonImmutable
    {
        return CarbonImmutable::parse($m)->startOfMonth();
    }

    /** সীমা দেয়া যায় এমন খাত: সব খরচ, পণ্যের কেনা দাম ছাড়া */
    public function accounts(): Collection
    {
        $this->coa->ensure();

        return Account::postable()->where('type', 'expense')->where('parent_id', '!=', $this->coa->get('grp_cogs')->id)->orderBy('code')->get();
    }

    /** @return array<int, float> account_id => খরচ (সব শাখা মিলিয়ে, বছর শেষের ক্লোজিং বাদ) */
    public function spent(CarbonImmutable $month): array
    {
        return DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('e.type', '!=', 'closing')
            ->whereBetween('e.entry_date', [$month->toDateString(), $month->endOfMonth()->toDateString()])->whereIn('l.account_id', $this->accounts()->modelKeys())
            ->groupBy('l.account_id')->selectRaw('l.account_id, sum(l.debit - l.credit) s')->pluck('s', 'account_id')->map(fn ($v) => round((float) $v, 2))->all();
    }

    /** @return Collection<int, array{account: Account, limit: float, spent: float, left: float, pct: ?float}> */
    public function rows(CarbonImmutable $month): Collection
    {
        $limits = Budget::whereDate('month', $month)->pluck('amount', 'account_id');
        $spent = $this->spent($month);

        return $this->accounts()->map(function (Account $a) use ($limits, $spent) {
            [$l, $s] = [(float) ($limits[$a->id] ?? 0), (float) ($spent[$a->id] ?? 0)];

            return ['account' => $a, 'limit' => $l, 'spent' => $s, 'left' => round($l - $s, 2), 'pct' => $l > 0 ? round($s * 100 / $l, 1) : null];
        })->values();
    }

    /** @param  array<int|string, mixed>  $limits  account_id => টাকা (খালি বা ০ = সীমা নেই) */
    public function save(CarbonImmutable $month, array $limits, User $by): void
    {
        $ok = $this->accounts()->modelKeys();
        DB::transaction(function () use ($month, $limits, $by, $ok) {
            foreach ($limits as $id => $v) {
                if (! in_array((int) $id, $ok, true)) {
                    continue;
                }
                if ($v !== null && $v !== '' && (! is_numeric($v) || $v < 0 || $v > 999999999)) {
                    throw new RuntimeException('Write each limit as a number.');
                }
                $amount = round((float) $v, 2);
                $b = Budget::whereDate('month', $month)->where('account_id', $id)->first();
                if ($amount <= 0) {
                    $b?->delete();
                } elseif (! $b) {
                    Budget::create(['month' => $month->toDateString(), 'account_id' => (int) $id, 'amount' => $amount, 'created_by' => $by->id]);
                } elseif (abs($b->amount - $amount) > 0.004) {
                    $b->update(['amount' => $amount, 'warned' => 0]); // সীমা বদলালে আবার সতর্কতা
                }
            }
        });
    }

    /** আগের মাসের সীমা, শুধু যেগুলো এই মাসে নেই। ফেরত দেয় কয়টা */
    public function copyLast(CarbonImmutable $month, User $by): int
    {
        $have = Budget::whereDate('month', $month)->pluck('account_id')->all();
        $old = Budget::whereDate('month', $month->subMonth())->whereNotIn('account_id', $have)->pluck('amount', 'account_id')->all();
        $this->save($month, $old, $by);

        return count($old);
    }

    /** budgets:check (রোজ সকালে): ৮০% আর ১০০% পার হলে একবার করে */
    public function check(): int
    {
        if (! self::on()) {
            return 0;
        }
        $month = self::month(today());
        $spent = $this->spent($month);
        $n = 0;
        foreach (Budget::with('account')->whereDate('month', $month)->where('amount', '>', 0)->get() as $b) {
            $pct = ($spent[$b->account_id] ?? 0) * 100 / $b->amount;
            $level = $pct >= 100 ? 100 : ($pct >= 80 ? 80 : 0);
            if ($level > $b->warned) {
                $b->update(['warned' => $level]);
                StaffBell::ring('budgets', $b->account->name.': '.($level === 100 ? 'budget is finished' : 'more than 80% of the budget is spent'),
                    'Tk '.number_format($spent[$b->account_id]).' of Tk '.number_format($b->amount).' in '.$month->format('F'), BudgetPage::getUrl(panel: 'admin'), 'heroicon-o-chart-pie', $level === 100 ? 'danger' : 'warning');
                $n++;
            }
        }

        return $n;
    }
}
