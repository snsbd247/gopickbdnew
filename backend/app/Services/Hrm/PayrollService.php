<?php

namespace App\Services\Hrm;

use App\Models\Account;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryAdvance;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * মাসিক বেতন (ফেজ ১৪): draft (হিসাব বানানো, ওভারটাইম/বোনাস/কাটা বসানো) → approved (হিসাবে খরচ) → paid।
 *
 * নিয়ম (বাংলাদেশে প্রচলিত):
 * - এক দিনের বেতন = মোট মাসিক বেতন ÷ ৩০; অনুপস্থিতির দিন × এক দিনের বেতন কাটা।
 * - অনুপস্থিতি = কাজের দিন − (উপস্থিত + দেরি + অর্ধদিবস×½ + বেতনসহ ছুটি)। মাসে কোনো হাজিরাই না থাকলে পুরো উপস্থিত ধরা হয়
 *   (যারা হাজিরা রাখে না তাদের বেতন কাটে না)। মাসের মাঝে যোগ দিলে যোগদানের আগের দিনগুলো অনুপস্থিত।
 * - ওভারটাইম: ঘণ্টা × (মূল বেতন ÷ ২০৮ × ২)।
 * - অগ্রিম: প্রতিটা খোলা অগ্রিমের কিস্তি (বাকির বেশি নয়)।
 * - v1.43.0: ওভারটাইম চাইলে হাজিরা থেকে অটো; উৎসব বোনাস (বেসিক/মোট বেতনের %); প্রতিটা স্টাফকে আলাদা বা আংশিক বেতন —
 *   সব স্লিপের টাকা দেয়া শেষ হলে মাসটা নিজে থেকে "Paid"।
 * - v1.47.0: কাজের দিন কর্মীর রোস্টার ধরে; বিক্রির কমিশন (Commissions); প্রতি N লেটে ১ দিনের বেতন কাটা; বেতন দিলে SMS।
 */
class PayrollService
{
    /** @var array<int, array> generate() চলার সময়: employee id => এই মাসের কমিশন */
    private array $commissions = [];

    public function __construct(private HrService $hr) {}

    public function generate(string $month, ?User $by = null): PayrollRun
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            throw new RuntimeException('Month must look like 2026-12.');
        }
        if (PayrollRun::where('month', $month)->exists()) {
            throw new RuntimeException('Payroll for this month already exists.');
        }

        return DB::transaction(function () use ($month, $by) {
            [$start, $end] = $this->range($month);
            $run = PayrollRun::create(['month' => $month, 'status' => 'draft', 'working_days' => count($this->hr->workingDates($start, $end)), 'created_by' => $by?->id]);
            // মাসের বেতন সব শাখার কর্মীদের একসাথে (শাখা অনুযায়ী পে-স্লিপ দেখা যায়)
            $staff = Employee::withoutGlobalScope('branch')->where('joining_date', '<=', $end->toDateString())
                ->where(fn ($q) => $q->where('status', 'active')->orWhere('exit_date', '>=', $start->toDateString()))
                ->orderBy('employee_code')->get();
            app(Roster::class)->load($staff->modelKeys(), $start->toDateString(), $end->toDateString());
            $this->commissions = Commissions::on() ? app(Commissions::class)->month($month, $staff) : [];
            $staff->each(fn (Employee $e) => $this->fill(new Payslip(['payroll_run_id' => $run->id, 'employee_id' => $e->id]), $e, $start, $end)->save());
            $this->total($run);

            return $run->load('payslips');
        });
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(string $month): array
    {
        $start = Carbon::parse($month.'-01')->startOfDay();

        return [$start, $start->copy()->endOfMonth()->startOfDay()];
    }

    private function fill(Payslip $p, Employee $e, Carbon $start, Carbon $end): Payslip
    {
        $wdAll = $this->hr->workingDates($start, $end, $e);
        $from = $e->joining_date && $e->joining_date->gt($start) ? $e->joining_date : $start;
        $to = $e->exit_date && $e->exit_date->lt($end) ? $e->exit_date : $end;
        $wdEmployed = $this->hr->workingDates($from, $to, $e);

        $rows = Attendance::where('employee_id', $e->id)->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get();
        $paidLeave = $this->paidLeaveDays($e, $wdEmployed);
        if ($rows->isEmpty()) {
            $present = count($wdEmployed) - $paidLeave; // হাজিরা রাখা হয় না — চাকরির সব কাজের দিন উপস্থিত
        } else {
            $present = $rows->whereIn('status', ['present', 'late'])->count() + 0.5 * $rows->where('status', 'half_day')->count();
        }
        // হাজিরা শিটে হাতে "Holiday" দেয়া কাজের দিন: ছুটি, বেতন কাটে না
        $handHoliday = $rows->where('status', 'holiday')->filter(fn ($r) => in_array($r->date->toDateString(), $wdEmployed, true))->count();
        $absent = max(0, count($wdAll) - $present - $paidLeave - $handHoliday);
        // লেটে কাটা (v1.47.0): প্রতি N বার লেটে ১ দিনের বেতন; সেটিং ০ = বন্ধ
        $every = HrService::lateCutEvery();
        $lates = HrService::lateDays($rows);
        $perDay = ((float) $e->basic_salary + $e->allowances()) / 30;
        $commission = $this->commissions[$e->id] ?? null;

        $p->fill([
            // অটো ওভারটাইম চালু থাকলে হাজিরার Out সময় থেকে (v1.43.0)
            'overtime_hours' => HrService::overtimeAuto() ? HrService::overtimeHours($rows) : (float) $p->overtime_hours,
            'basic' => $e->basic_salary, 'allowances' => $e->allowances(), 'working_days' => count($wdAll),
            'late_count' => $lates, 'late_deduction' => $every ? round(intdiv($lates, $every) * $perDay, 2) : 0,
            'commission' => $commission['amount'] ?? 0, 'commission_note' => $commission ? Commissions::note($commission) : null,
            'present_days' => $present, 'paid_leave_days' => $paidLeave, 'absent_days' => $absent,
            'advance_deduction' => round((float) SalaryAdvance::where('employee_id', $e->id)->where('status', 'open')->get()
                ->sum(fn ($a) => min((float) $a->installment, (float) $a->remaining)), 2),
        ]);

        return $this->compute($p, $e);
    }

    private function paidLeaveDays(Employee $e, array $dates): float
    {
        if (! $dates) {
            return 0;
        }
        $leaves = LeaveRequest::with('type')->where('employee_id', $e->id)->where('status', 'approved')
            ->where('from_date', '<=', end($dates))->where('to_date', '>=', $dates[0])->get()->filter(fn ($l) => $l->type?->is_paid);
        $n = 0;
        foreach ($dates as $d) {
            if ($leaves->contains(fn ($l) => $d >= $l->from_date->toDateString() && $d <= $l->to_date->toDateString())) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * ঘর বদলালে (ওভারটাইম ঘণ্টা, বোনাস, অন্য কাটা) আবার হিসাব।
     * Draft-এ যা কাটতে চাওয়া হয়েছে সেটাই লেখা থাকে (পরে হাজিরা ঠিক করলে যেন হারিয়ে না যায়), net-এ শুধু যতটা কাটা যায়; $final (Approve) হলে কাটা অঙ্কই বসে।
     */
    public function compute(Payslip $p, ?Employee $e = null, bool $final = false): Payslip
    {
        $e ??= $p->employee;
        $monthly = (float) $p->basic + (float) $p->allowances;
        $perDay = $monthly / 30;
        $otRate = (float) $p->basic / 208 * 2;
        $p->overtime_amount = round((float) $p->overtime_hours * $otRate, 2);
        $p->absence_deduction = round(min($monthly, (float) $p->absent_days * $perDay), 2);
        $p->gross = round($monthly + (float) $p->overtime_amount + (float) $p->bonus + (float) $p->commission, 2);
        // কাটা যায় শুধু যতটা বেতন আছে (আগে অন্য কাটা, তারপর অগ্রিম); অগ্রিমের কিস্তি খোলা অগ্রিমের বেশি নয় — বাকিটা পরের মাসে কাটবে
        $left = max(0, round($p->gross - (float) $p->absence_deduction - (float) $p->late_deduction, 2));
        $other = round(min((float) $p->other_deduction, $left), 2);
        $left = round($left - $other, 2);
        $advance = 0.0;
        if ((float) $p->advance_deduction > 0) {
            $open = (float) SalaryAdvance::where('employee_id', $p->employee_id)->where('status', 'open')->sum('remaining');
            $advance = round(min((float) $p->advance_deduction, $left, $open), 2);
        }
        if ($final) {
            [$p->other_deduction, $p->advance_deduction] = [$other, $advance];
        }
        $p->net = round($left - $advance, 2);

        return $p;
    }

    public function update(Payslip $p, array $data): Payslip
    {
        if ($p->run->status !== 'draft') {
            throw new RuntimeException('Approved payroll cannot be changed.');
        }
        $p->fill(collect($data)->only(['overtime_hours', 'bonus', 'bonus_note', 'commission', 'commission_note', 'late_deduction', 'other_deduction', 'absent_days', 'advance_deduction', 'note'])
            ->map(fn ($v, $k) => in_array($k, ['note', 'bonus_note', 'commission_note'], true) ? ($v === '' ? null : $v) : max(0, (float) $v))->all());
        $this->compute($p)->save();
        $this->total($p->run);

        return $p;
    }

    private function total(PayrollRun $run): void
    {
        $run->update(['total_net' => round((float) $run->payslips()->sum('net'), 2)]);
    }

    public function regenerate(PayrollRun $run, ?User $by = null): PayrollRun
    {
        if ($run->status !== 'draft') {
            throw new RuntimeException('Only a draft payroll can be rebuilt.');
        }
        $month = $run->month;
        DB::transaction(fn () => $run->delete());

        return $this->generate($month, $by);
    }

    /** অনুমোদন: অগ্রিমের কিস্তি কাটা, হিসাবে বেতনের খরচ আর দেনা */
    public function approve(PayrollRun $run): PayrollRun
    {
        if ($run->status !== 'draft') {
            throw new RuntimeException('This payroll is already '.$run->status.'.');
        }

        return DB::transaction(function () use ($run) {
            // একই সময়ে দুজন Approve চাপলে অগ্রিম যেন দুবার না কাটে
            if (PayrollRun::whereKey($run->id)->lockForUpdate()->value('status') !== 'draft') {
                throw new RuntimeException('This payroll is already approved.');
            }
            $run->load('payslips.employee');
            foreach ($run->payslips as $p) {
                $this->compute($p, null, true)->save();
                $left = (float) $p->advance_deduction;
                foreach (SalaryAdvance::where('employee_id', $p->employee_id)->where('status', 'open')->orderBy('given_on')->lockForUpdate()->get() as $a) {
                    if ($left <= 0) {
                        break;
                    }
                    $take = min($left, (float) $a->remaining);
                    $rem = round((float) $a->remaining - $take, 2);
                    $a->update(['remaining' => $rem, 'status' => $rem <= 0 ? 'closed' : 'open']);
                    $left -= $take;
                }
            }
            $this->total($run);
            $run->update(['status' => 'approved', 'approved_at' => now()]);

            if (AutoPoster::on()) {
                $coa = app(ChartOfAccounts::class);
                // খরচ = যা কর্মী পেল + অগ্রিমে কাটা + অন্য কাটা (অনুপস্থিতি আর লেটের কাটা খরচই কমায়)
                $earned = round($run->payslips->sum(fn ($p) => (float) $p->net + (float) $p->advance_deduction + (float) $p->other_deduction), 2);
                try {
                    app(Ledger::class)->post(Carbon::parse($run->month.'-01')->endOfMonth(), [
                        ['account' => $coa->get('salaries'), 'debit' => $earned, 'memo' => $run->label()],
                        ['account' => $coa->get('salary_payable'), 'credit' => round((float) $run->payslips->sum('net'), 2)],
                        ['account' => $coa->get('staff_advance'), 'credit' => round((float) $run->payslips->sum('advance_deduction'), 2), 'memo' => 'Advance installments'],
                        ['account' => $coa->get('other_income'), 'credit' => round((float) $run->payslips->sum('other_deduction'), 2), 'memo' => 'Salary deductions'],
                    ], ['type' => 'auto', 'source' => $run, 'event' => 'payroll.approved', 'narration' => 'Salaries for '.$run->label()]);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return $run;
        });
    }

    /**
     * উৎসব বোনাস (মালিক 2026-12-26): সব স্লিপে বেসিক বা মোট বেতনের % বোনাস। চাকরির মেয়াদ $minMonths-এর কম হলে বোনাস নেই।
     * শুধু Draft মাসে; আগের বোনাসের ঘর বদলে যায়।
     */
    public function festivalBonus(PayrollRun $run, float $percent, string $base = 'basic', int $minMonths = 0, ?string $note = null): int
    {
        if ($run->status !== 'draft') {
            throw new RuntimeException('Bonus can only be added to a draft payroll.');
        }
        if ($percent <= 0 || $percent > 500) {
            throw new RuntimeException('Bonus percent must be between 1 and 500.');
        }
        $monthEnd = Carbon::parse($run->month.'-01')->endOfMonth();
        $n = 0;
        DB::transaction(function () use ($run, $percent, $base, $minMonths, $note, $monthEnd, &$n) {
            foreach ($run->payslips()->with('employee')->get() as $p) {
                $joined = $p->employee?->joining_date;
                $eligible = ! $minMonths || ($joined && $joined->copy()->addMonths($minMonths)->lte($monthEnd));
                $amount = $eligible ? round((($base === 'gross' ? (float) $p->basic + (float) $p->allowances : (float) $p->basic) * $percent / 100), 2) : 0;
                $p->bonus = $amount;
                $p->bonus_note = $amount > 0 ? ($note ?: 'Festival bonus').' ('.rtrim(rtrim(number_format($percent, 2), '0'), '.').'% of '.($base === 'gross' ? 'salary' : 'basic').')' : null;
                $this->compute($p)->save();
                $n += $amount > 0 ? 1 : 0;
            }
            $this->total($run);
        });

        return $n;
    }

    /**
     * একজন স্টাফকে বেতন দেয়া (পুরো বা আংশিক) — মাস Approved হতে হবে। হিসাবে: Salaries payable ↓, ক্যাশ/ব্যাংক ↓।
     */
    public function payOne(Payslip $p, float $amount, array $data = [], ?User $by = null): SalaryPayment
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new RuntimeException('Enter an amount to pay.');
        }

        return DB::transaction(function () use ($p, $amount, $data, $by) {
            $p = Payslip::with('run', 'employee')->lockForUpdate()->findOrFail($p->id);
            if ($p->run->status === 'draft') {
                throw new RuntimeException('Approve the payroll before paying.');
            }
            if ($amount > $p->due() + 0.001) {
                throw new RuntimeException('Only '.number_format($p->due(), 2).' is due for '.$p->employee?->name.'.');
            }
            $accountId = ! empty($data['account_id']) ? (int) $data['account_id'] : null;
            $pay = SalaryPayment::create([
                'payslip_id' => $p->id, 'employee_id' => $p->employee_id, 'amount' => $amount,
                'paid_on' => Carbon::parse($data['paid_on'] ?? now())->toDateString(),
                'method' => array_key_exists($data['method'] ?? '', SalaryPayment::METHODS) ? $data['method'] : ($p->employee?->salary_method ?: 'cash'),
                'account_id' => $accountId, 'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => $by?->id,
            ]);
            $paid = round((float) $p->paid_amount + $amount, 2);
            $p->update(['paid_amount' => $paid, 'paid_at' => $paid + 0.001 >= (float) $p->net ? now() : null]);

            if (AutoPoster::on()) {
                $coa = app(ChartOfAccounts::class);
                try {
                    app(Ledger::class)->post($pay->paid_on, [
                        ['account' => $coa->get('salary_payable'), 'debit' => $amount],
                        ['account' => $accountId ? Account::find($accountId) : $coa->forMethod($pay->method, $p->employee?->branch_id), 'credit' => $amount],
                    ], ['type' => 'auto', 'source' => $pay, 'event' => 'salary.paid', 'narration' => 'Salary '.$p->run->label().' — '.$p->employee?->name]);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            $this->settle($p->run, $accountId);
            if (\App\Jobs\SendPayslipSms::on() && $p->employee?->phone) {
                \App\Jobs\SendPayslipSms::dispatch($pay->id)->afterCommit();
            }

            return $pay;
        });
    }

    /** সব স্লিপ পরিশোধ হলে মাসটা Paid */
    private function settle(PayrollRun $run, ?int $accountId = null): void
    {
        $run->refresh();
        $left = $run->payslips()->get()->sum(fn (Payslip $p) => $p->due());
        if ($left <= 0 && $run->status !== 'paid') {
            $run->update(['status' => 'paid', 'paid_at' => now(), 'paid_from_account_id' => $accountId ?? $run->paid_from_account_id]);
        }
    }

    /** সবাইকে বাকি বেতন একসাথে (আগের "Mark as paid") — প্রতিটা স্টাফের আলাদা পেমেন্ট সারি */
    public function pay(PayrollRun $run, ?int $accountId = null, array $data = [], ?User $by = null): PayrollRun
    {
        if ($run->status !== 'approved') {
            throw new RuntimeException('Approve the payroll before paying.');
        }

        return DB::transaction(function () use ($run, $accountId, $data, $by) {
            foreach ($run->payslips()->with('employee')->get() as $p) {
                if ($p->due() > 0) {
                    $this->payOne($p, $p->due(), ['account_id' => $accountId, 'method' => $p->employee?->salary_method] + $data, $by);
                }
            }
            $this->settle($run, $accountId);

            return $run->refresh();
        });
    }

    /** বেতন শিটের সারাংশ: মোট নিট, দেয়া, বাকি, কতজন পুরো পেয়েছে */
    public function summary(PayrollRun $run): array
    {
        $slips = $run->payslips()->get();

        return [
            'net' => round((float) $slips->sum('net'), 2),
            'paid' => round((float) $slips->sum('paid_amount'), 2),
            'due' => round((float) $slips->sum(fn (Payslip $p) => $p->due()), 2),
            'staff' => $slips->count(),
            'paid_staff' => $slips->filter(fn (Payslip $p) => $p->due() <= 0)->count(),
        ];
    }
}
