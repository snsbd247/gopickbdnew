<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryPayment;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use App\Support\SimpleXlsx;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * স্যালারি শিট (v1.43.0, মালিক 2026-12-26): এক পাতায় সব স্টাফ — আয়, কাটা, নিট, দেয়া, বাকি, সই।
 * ?format=xlsx|csv দিলে Excel/CSV; নিচে বিকাশ/ব্যাংকের তালিকা (কার নম্বরে কত যাবে)।
 */
class SalarySheetController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings, int $run)
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless(Permissions::allows($user, 'payroll'), 403);
        $r = PayrollRun::findOrFail($run);
        $slips = Payslip::with(['employee.designation', 'employee.department', 'run'])->where('payroll_run_id', $r->id)->get()
            ->sortBy(fn (Payslip $p) => $p->employee?->employee_code)->values();

        $n = fn ($v) => number_format((float) $v, 2, '.', '');
        $cut = fn (Payslip $p) => $p->deductions();
        $head = ['#', 'Employee ID', 'Name', 'Designation', 'Present', 'Absent', 'Basic + allowances', 'Overtime', 'Bonus', 'Commission', 'Gross', 'Deductions', 'Net pay', 'Paid', 'Due', 'Paid by'];
        $line = fn (Payslip $p, int $i) => [
            $i + 1, $p->employee?->employee_code, $p->employee?->name, $p->employee?->designation?->name ?? '',
            (float) $p->present_days, (float) $p->absent_days, $n((float) $p->basic + (float) $p->allowances), $n($p->overtime_amount), $n($p->bonus), $n($p->commission),
            $n($p->gross), $n($cut($p)), $n($p->net), $n($p->paid_amount), $n($p->due()),
            trim((SalaryPayment::METHODS[$p->employee?->salary_method ?? 'cash'] ?? 'Cash').' '.($p->employee?->salary_account ?? '')),
        ];
        $totals = ['', '', 'Total', '', '', '', $n($slips->sum(fn ($p) => (float) $p->basic + (float) $p->allowances)), $n($slips->sum('overtime_amount')), $n($slips->sum('bonus')), $n($slips->sum('commission')),
            $n($slips->sum('gross')), $n($slips->sum($cut)), $n($slips->sum('net')), $n($slips->sum('paid_amount')), $n($slips->sum(fn ($p) => $p->due())), ''];

        $format = $request->query('format');
        if (in_array($format, ['xlsx', 'csv'], true)) {
            $matrix = [['Salary sheet', $r->label(), \App\Support\Brand::name()], $head, ...$slips->map($line)->all(), $totals];
            $name = 'salary-sheet-'.$r->month.'.'.$format;
            if ($format === 'xlsx') {
                $bin = SimpleXlsx::build($matrix, 'Salary sheet');

                return response()->streamDownload(fn () => print ($bin), $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
            }

            return response()->streamDownload(function () use ($matrix) {
                $h = fopen('php://output', 'w');
                fwrite($h, "\xEF\xBB\xBF");
                foreach ($matrix as $row) {
                    fputcsv($h, $row);
                }
                fclose($h);
            }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->view('print.salary-sheet', [
            'run' => $r, 'slips' => $slips, 'cut' => $cut, 'com' => $slips->contains(fn ($p) => (float) $p->commission > 0),
            'byMethod' => $slips->filter(fn ($p) => (float) $p->net > 0)->groupBy(fn ($p) => $p->employee?->salary_method ?: 'cash'),
            'site' => ['name' => \App\Support\Brand::name(), 'logo' => \App\Support\Brand::logo(),
                'address' => $settings->get('general.address_en'), 'phone' => $settings->get('general.phone')],
        ]);
    }
}
