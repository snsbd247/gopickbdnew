<?php

namespace App\Services\Hrm;

use App\Models\Account;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryAdvance;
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
 */
class PayrollService
{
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
            Employee::withoutGlobalScope('branch')->where('joining_date', '<=', $end->toDateString())
                ->where(fn ($q) => $q->where('status', 'active')->orWhere('exit_date', '>=', $start->toDateString()))
                ->orderBy('employee_code')->get()
                ->each(fn (Employee $e) => $this->fill(new Payslip(['payroll_run_id' => $run->id, 'employee_id' => $e->id]), $e, $start, $end)->save());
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
        $wdAll = $this->hr->workingDates($start, $end);
        $from = $e->joining_date && $e->joining_date->gt($start) ? $e->joining_date : $start;
        $to = $e->exit_date && $e->exit_date->lt($end) ? $e->exit_date : $end;
        $wdEmployed = $this->hr->workingDates($from, $to);

        $rows = Attendance::where('employee_id', $e->id)->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get();
        $paidLeave = $this->paidLeaveDays($e, $wdEmployed);
        if ($rows->isEmpty()) {
            $present = count($wdEmployed) - $paidLeave; // হাজিরা রাখা হয় না — চাকরির সব কাজের দিন উপস্থিত
        } else {
            $present = $rows->whereIn('status', ['present', 'late'])->count() + 0.5 * $rows->where('status', 'half_day')->count();
        }
        $absent = max(0, count($wdAll) - $present - $paidLeave);

        $p->fill([
            'basic' => $e->basic_salary, 'allowances' => $e->allowances(), 'working_days' => count($wdAll),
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

    /** ঘর বদলালে (ওভারটাইম ঘণ্টা, বোনাস, অন্য কাটা) আবার হিসাব */
    public function compute(Payslip $p, ?Employee $e = null): Payslip
    {
        $e ??= $p->employee;
        $monthly = (float) $p->basic + (float) $p->allowances;
        $perDay = $monthly / 30;
        $otRate = (float) $p->basic / 208 * 2;
        $p->overtime_amount = round((float) $p->overtime_hours * $otRate, 2);
        $p->absence_deduction = round(min($monthly, (float) $p->absent_days * $perDay), 2);
        $p->gross = round($monthly + (float) $p->overtime_amount + (float) $p->bonus, 2);
        $p->net = round(max(0, $p->gross - (float) $p->absence_deduction - (float) $p->advance_deduction - (float) $p->other_deduction), 2);

        return $p;
    }

    public function update(Payslip $p, array $data): Payslip
    {
        if ($p->run->status !== 'draft') {
            throw new RuntimeException('Approved payroll cannot be changed.');
        }
        $p->fill(collect($data)->only(['overtime_hours', 'bonus', 'other_deduction', 'absent_days', 'advance_deduction', 'note'])
            ->map(fn ($v, $k) => $k === 'note' ? $v : max(0, (float) $v))->all());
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
            $run->load('payslips.employee');
            foreach ($run->payslips as $p) {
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
            $run->update(['status' => 'approved', 'approved_at' => now()]);

            if (AutoPoster::on()) {
                $coa = app(ChartOfAccounts::class);
                $earned = round($run->payslips->sum(fn ($p) => (float) $p->gross - (float) $p->absence_deduction), 2);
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

    public function pay(PayrollRun $run, ?int $accountId = null): PayrollRun
    {
        if ($run->status !== 'approved') {
            throw new RuntimeException('Approve the payroll before paying.');
        }

        return DB::transaction(function () use ($run, $accountId) {
            $run->update(['status' => 'paid', 'paid_at' => now(), 'paid_from_account_id' => $accountId]);
            if (AutoPoster::on() && (float) $run->total_net > 0) {
                $coa = app(ChartOfAccounts::class);
                try {
                    app(Ledger::class)->post(now(), [
                        ['account' => $coa->get('salary_payable'), 'debit' => (float) $run->total_net],
                        ['account' => $accountId ? Account::find($accountId) : $coa->get('cash'), 'credit' => (float) $run->total_net],
                    ], ['type' => 'auto', 'source' => $run, 'event' => 'payroll.paid', 'narration' => 'Salaries paid — '.$run->label()]);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return $run;
        });
    }
}
