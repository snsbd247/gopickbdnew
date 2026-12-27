<?php

namespace App\Services\Loans;

use App\Filament\Resources\LoanResource;
use App\Models\Account;
use App\Models\Loan;
use App\Models\LoanInstalment;
use App\Models\OwnerMove;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Support\Modules;
use App\Support\StaffBell;
use App\Sync\Node;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * নেয়া ঋণ আর মালিকের টাকা (মডিউল loans, plan.md §১৪.ঠ ১৭)।
 * আসল টাকা দেনা (Loans payable), সুদ খরচ (Loan interest) — প্রতিটা কিস্তিতে আলাদা, ভাউচার নিজে বসে।
 */
class Loans
{
    public const MODULE = 'loans';

    public const REMIND_DAYS = 3;

    public function __construct(private Ledger $ledger, private ChartOfAccounts $coa) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && AutoPoster::on() && ! Node::isLocal();
    }

    /** @return array<int, array{seq:int, due_on:CarbonImmutable, principal:float, interest:float}> */
    public static function schedule(float $principal, float $rate, int $months, string $method, CarbonImmutable $first): array
    {
        $r = $rate / 1200;
        $emi = $r > 0 ? $principal * $r / (1 - (1 + $r) ** -$months) : $principal / $months;
        $flat = round($principal * $rate / 100 * $months / 12, 2);
        [$left, $leftInt, $out] = [$principal, $flat, []];
        for ($i = 1; $i <= $months; $i++) {
            $last = $i === $months;
            if ($method === 'flat') {
                $int = $last ? $leftInt : round($flat / $months, 2);
                $leftInt = round($leftInt - $int, 2);
                $p = $last ? $left : round($principal / $months, 2);
            } else {
                $int = round($left * $r, 2);
                $p = $last ? $left : min($left, round($emi - $int, 2));
            }
            $left = round($left - $p, 2);
            $out[] = ['seq' => $i, 'due_on' => $first->addMonthsNoOverflow($i - 1), 'principal' => round($p, 2), 'interest' => $int];
        }

        return $out;
    }

    /** @param  array<string, mixed>  $d */
    public function create(array $d, User $by): Loan
    {
        $p = round((float) ($d['principal'] ?? 0), 2);
        $fee = round((float) ($d['fee'] ?? 0), 2);
        $rate = (float) ($d['rate'] ?? 0);
        $months = (int) ($d['months'] ?? 0);
        $old = (bool) ($d['is_opening'] ?? false);
        $on = CarbonImmutable::parse($d['starts_on'])->startOfDay();
        $first = CarbonImmutable::parse($d['first_due_on'])->startOfDay();
        $this->must($p > 0, 'Enter the loan amount.');
        $this->must($months >= 1 && $months <= 480, 'Months must be 1 to 480.');
        $this->must($rate >= 0 && $rate <= 100, 'Interest must be 0 to 100% a year.');
        $this->must(isset(Loan::METHODS[$d['method'] ?? '']) && isset(Loan::KINDS[$d['kind'] ?? '']), 'Choose how the interest is counted.');
        $this->must(! $on->isFuture(), 'The date cannot be in the future.');
        $this->must($first->gte($on), 'The first instalment is before the loan date.');
        $this->must($old || $this->cash($d['account_id'] ?? 0), 'Choose the account the money came to.');
        $fee = $old ? 0.0 : $fee;
        $this->must($fee >= 0 && $fee < $p, 'The fee must be less than the loan.');

        return DB::transaction(function () use ($d, $by, $p, $fee, $rate, $months, $old, $on, $first) {
            $last = Loan::lockForUpdate()->orderByDesc('id')->value('loan_no');
            $l = Loan::create(['loan_no' => 'LN-'.str_pad((string) ($last ? (int) substr($last, 3) + 1 : 1), 4, '0', STR_PAD_LEFT), 'kind' => $d['kind'], 'lender' => mb_substr(trim($d['lender']), 0, 160), 'reference' => $d['reference'] ?? null,
                'principal' => $p, 'rate' => $rate, 'method' => $d['method'], 'months' => $months, 'starts_on' => $on, 'first_due_on' => $first, 'is_opening' => $old, 'account_id' => $old ? null : (int) $d['account_id'], 'fee' => $fee, 'note' => $d['note'] ?? null, 'created_by' => $by->id]);
            $l->instalments()->createMany(self::schedule($p, $rate, $months, $l->method, $first));
            $lines = $old ? [['account' => $this->coa->get('opening_equity'), 'debit' => $p]]
                : [['account' => $l->account_id, 'debit' => round($p - $fee, 2)], ['account' => $this->coa->get('bank_charges'), 'debit' => $fee, 'memo' => 'Loan fee']];
            $this->ledger->post($on, [...$lines, ['account' => $this->coa->get('loans_payable'), 'credit' => $p, 'memo' => $l->loan_no]],
                ['type' => 'auto', 'source' => $l, 'event' => 'loan.received', 'narration' => 'Loan '.$l->loan_no.' from '.$l->lender, 'created_by' => $by->id]);

            return $l;
        });
    }

    /**
     * পরের কিস্তি দেয়া। ব্যাংক অন্য অঙ্ক কাটলে (আসল বদলালে) বাকি কিস্তি নতুন করে ভাগ হয়।
     *
     * @param  array{paid_on:string, account_id:int|string, principal:mixed, interest?:mixed, extra?:mixed}  $d
     */
    public function pay(Loan $l, array $d, User $by): LoanInstalment
    {
        return DB::transaction(function () use ($l, $d, $by) {
            $l = Loan::lockForUpdate()->findOrFail($l->id);
            $i = $l->next() ?? throw new RuntimeException('This loan is already paid off.');
            [$p, $int, $extra] = array_map(fn ($k) => round((float) ($d[$k] ?? 0), 2), ['principal', 'interest', 'extra']);
            $on = CarbonImmutable::parse($d['paid_on'])->startOfDay();
            $left = $l->left();
            $rest = $l->instalments->whereNull('paid_on')->count() - 1;
            $this->must($p >= 0 && $int >= 0 && $extra >= 0 && $p + $int + $extra > 0, 'Check the amounts.');
            $this->must($p <= $left + 0.004, 'Only Tk '.number_format($left, 2).' of the loan is left.');
            $this->must($rest > 0 || abs($p - $left) < 0.005, 'This is the last instalment, so the loan part must be Tk '.number_format($left, 2).'.');
            $this->must(! $on->isFuture() && $on->gte($l->starts_on), 'Check the date.');
            $this->must($this->cash($d['account_id'] ?? 0), 'Choose the account the money went from.');

            $changed = abs($p - $i->principal) > 0.004;
            $i->update(['principal' => $p, 'interest' => $int, 'extra' => $extra, 'paid_on' => $on, 'account_id' => (int) $d['account_id'], 'paid_by' => $by->id]);
            $bal = round($left - $p, 2);
            $todo = $l->instalments()->whereNull('paid_on')->get();
            if ($bal < 0.005) {
                $l->instalments()->whereNull('paid_on')->delete(); // আগেই সব শোধ
            } elseif ($changed) {
                foreach (self::schedule($bal, $l->rate, $todo->count(), $l->method, CarbonImmutable::parse($todo->first()->due_on)) as $k => $x) {
                    $todo[$k]->update(['principal' => $x['principal'], 'interest' => $x['interest']]);
                }
            }
            $this->ledger->post($on, [
                ['account' => $this->coa->get('loans_payable'), 'debit' => $p, 'memo' => $l->loan_no],
                ['account' => $this->coa->get('loan_interest'), 'debit' => $int],
                ['account' => $this->coa->get('bank_charges'), 'debit' => $extra],
                ['account' => (int) $d['account_id'], 'credit' => $i->total()],
            ], ['type' => 'auto', 'source' => $i, 'event' => 'loan.paid', 'narration' => 'Loan '.$l->loan_no.' instalment '.$i->seq.' — '.$l->lender, 'created_by' => $by->id]);
            $l->update(['closed_at' => $bal < 0.005 ? now() : null]);

            return $i;
        });
    }

    /** শেষ দেয়া কিস্তি ভুল হলে ফেরানো (উল্টো ভাউচার) */
    public function undo(Loan $l, User $by): void
    {
        DB::transaction(function () use ($l) {
            $l = Loan::lockForUpdate()->findOrFail($l->id);
            $i = $l->instalments->whereNotNull('paid_on')->last() ?? throw new RuntimeException('Nothing is paid yet.');
            $this->ledger->reverseFor($i, 'loan.paid', 'payment removed');
            $i->update(['paid_on' => null, 'account_id' => null, 'paid_by' => null, 'extra' => 0]);
            $l->update(['closed_at' => null]);
        });
    }

    public function remove(Loan $l): void
    {
        DB::transaction(function () use ($l) {
            $l = Loan::lockForUpdate()->findOrFail($l->id);
            $this->must($l->instalments()->whereNotNull('paid_on')->doesntExist(), 'Instalments were paid. Undo them first.');
            $this->ledger->reverseFor($l, 'loan.received', 'loan deleted');
            $l->delete();
        });
    }

    /** @param  array{name:string, kind:string, amount:mixed, moved_on:string, account_id:int|string, note?:?string}  $d */
    public function ownerMove(array $d, User $by): OwnerMove
    {
        $amount = round((float) $d['amount'], 2);
        $on = CarbonImmutable::parse($d['moved_on'])->startOfDay();
        $this->must($amount > 0 && isset(OwnerMove::KINDS[$d['kind']]), 'Enter the amount.');
        $this->must(! $on->isFuture(), 'The date cannot be in the future.');
        $this->must($this->cash($d['account_id'] ?? 0), 'Choose the account.');

        return DB::transaction(function () use ($d, $by, $amount, $on) {
            $m = OwnerMove::create(['name' => mb_substr(trim($d['name']), 0, 120), 'kind' => $d['kind'], 'amount' => $amount, 'moved_on' => $on, 'account_id' => (int) $d['account_id'], 'note' => $d['note'] ?? null, 'created_by' => $by->id]);
            $in = $m->kind === 'in';
            $this->ledger->post($on, [
                ['account' => $in ? $m->account_id : $this->coa->get('drawings'), 'debit' => $amount, 'memo' => $m->name],
                ['account' => $in ? $this->coa->get('capital') : $m->account_id, 'credit' => $amount, 'memo' => $m->name],
            ], ['type' => 'auto', 'source' => $m, 'event' => 'owner.moved', 'narration' => $m->name.($in ? ' put money in' : ' took money out').($m->note ? ' — '.$m->note : ''), 'created_by' => $by->id]);

            return $m;
        });
    }

    public function removeMove(OwnerMove $m): void
    {
        DB::transaction(function () use ($m) {
            $this->ledger->reverseFor($m, 'owner.moved', 'entry deleted');
            $m->delete();
        });
    }

    /** loans:remind (রোজ সকালে): ৩ দিন আগে একবার, দেরি হলে আরেকবার */
    public function remind(): int
    {
        if (! self::on()) {
            return 0;
        }
        $n = 0;
        foreach (LoanInstalment::with('loan')->whereNull('paid_on')->where('reminded', '<', 2)->whereDate('due_on', '<=', today()->addDays(self::REMIND_DAYS))->orderBy('due_on')->get() as $i) {
            $late = $i->due_on->lt(today());
            if ($i->reminded >= ($late ? 2 : 1)) {
                continue;
            }
            $i->update(['reminded' => $late ? 2 : 1]);
            StaffBell::ring('loans', $late ? 'Loan instalment is late' : 'Loan instalment on '.$i->due_on->format('j M'), $i->loan->lender.' · Tk '.number_format($i->total(), 2).' · '.$i->due_on->format('j M Y'),
                LoanResource::getUrl('view', ['record' => $i->loan_id], panel: 'admin'), 'heroicon-o-building-library', $late ? 'danger' : 'warning');
            $n++;
        }

        return $n;
    }

    private function cash(mixed $id): bool
    {
        return Account::postable()->where('is_cash_bank', true)->whereKey((int) $id)->exists();
    }

    private function must(bool $ok, string $msg): void
    {
        $ok || throw new RuntimeException($msg);
    }
}
