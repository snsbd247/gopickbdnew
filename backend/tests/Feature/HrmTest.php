<?php

namespace Tests\Feature;

use App\Filament\Pages\AttendanceSheet;
use App\Filament\Pages\MyHr;
use App\Filament\Resources\DepartmentResource;
use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\HolidayResource;
use App\Filament\Resources\LeaveRequestResource;
use App\Filament\Resources\LeaveTypeResource;
use App\Filament\Resources\PayrollRunResource;
use App\Filament\Resources\SalaryAdvanceResource;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Hrm\HrService;
use App\Services\Hrm\PayrollService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** ফেজ ১৪ — HRM */
class HrmTest extends TestCase
{
    use RefreshDatabase;

    private HrService $hr;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->hr = app(HrService::class);
        $this->admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->admin->assignRole(User::ROLE_SUPER_ADMIN);
    }

    private function emp(array $over = []): Employee
    {
        return Employee::create($over + ['employee_code' => Employee::nextCode(), 'name' => 'Rahim', 'joining_date' => '2026-01-01',
            'basic_salary' => 20000, 'house_rent' => 8000, 'medical' => 1000, 'conveyance' => 1000]);
    }

    private function bal(string $k): float
    {
        return app(Ledger::class)->balance(app(ChartOfAccounts::class)->get($k));
    }

    public function test_working_days_leave_and_attendance(): void
    {
        // নভেম্বর ২০২৬: ৩০ দিন, ৪টা শুক্রবার, আর একটা ছুটির দিন
        Holiday::create(['date' => '2026-11-10', 'name' => 'Test holiday']);
        $this->assertCount(25, $this->hr->workingDates('2026-11-01', '2026-11-30'));

        $e = $this->emp();
        $casual = LeaveType::where('name', 'Casual leave')->first(); // ১০ দিন/বছর
        $l = $this->hr->requestLeave($e, $casual->id, '2026-11-08', '2026-11-11'); // ৮,৯,১১ (১০ ছুটি)
        $this->assertSame(3.0, (float) $l->days);
        $this->hr->decideLeave($l, true, $this->admin);
        $this->assertSame(3, Attendance::where('employee_id', $e->id)->where('status', 'leave')->count());
        $this->assertSame(7.0, $this->hr->leaveBalance($e, $casual, 2026));

        $this->expectException(\RuntimeException::class);
        $this->hr->requestLeave($e, $casual->id, '2026-12-01', '2026-12-20'); // ব্যালেন্সের বেশি
    }

    public function test_self_check_in_late_and_csv_import(): void
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $e = $this->emp(['user_id' => $u->id]);
        Carbon::setTestNow('2026-11-12 10:40:00');
        $a = $this->hr->selfCheck($u);
        $this->assertSame(['late', 'self'], [$a->status, $a->source]);
        Carbon::setTestNow('2026-11-12 18:05:00');
        $this->assertSame('18:05:00', $this->hr->selfCheck($u)->check_out);
        Carbon::setTestNow();

        $csv = tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($csv, "employee_code,date,check_in,check_out,status\n{$e->employee_code},2026-11-13,09:55,18:00,\nNOPE,2026-11-13,,,absent\n");
        $res = $this->hr->importCsv($csv);
        $this->assertSame(1, $res['saved']);
        $this->assertCount(1, $res['errors']);
        $this->assertSame('present', Attendance::where('employee_id', $e->id)->whereDate('date', '2026-11-13')->value('status'));
    }

    public function test_payroll_absence_overtime_advance_and_accounting(): void
    {
        $full = $this->emp(['name' => 'No attendance']);                 // হাজিরা রাখা হয় না → পুরো বেতন
        $tracked = $this->emp(['name' => 'Tracked']);
        $dates = $this->hr->workingDates('2026-11-01', '2026-11-30');      // ২৬ দিন
        foreach (array_slice($dates, 0, 24) as $d) {
            $this->hr->mark($tracked, $d, 'present');                      // ২ দিন অনুপস্থিত
        }
        $this->hr->giveAdvance($tracked, 3000, 1000, null, 'Eid', '2026-11-05', $this->admin);
        $this->assertSame(3000.0, $this->bal('staff_advance'));

        $svc = app(PayrollService::class);
        $run = $svc->generate('2026-11', $this->admin);
        $this->assertSame(26, $run->working_days);
        $a = $run->payslips->firstWhere('employee_id', $full->id);
        $b = $run->payslips->firstWhere('employee_id', $tracked->id);
        $this->assertSame([0.0, 30000.0], [(float) $a->absent_days, (float) $a->net]);
        $this->assertSame([2.0, 2000.0, 1000.0], [(float) $b->absent_days, (float) $b->absence_deduction, (float) $b->advance_deduction]); // ৩০০০০÷৩০×২
        $svc->update($b, ['overtime_hours' => 10, 'bonus' => 500]);
        $b->refresh();
        $this->assertEqualsWithDelta(1923.08, (float) $b->overtime_amount, 0.01); // ২০০০০÷২০৮×২×১০
        $this->assertEqualsWithDelta(30000 + 1923.08 + 500 - 2000 - 1000, (float) $b->net, 0.01);

        $this->expectExceptionMessage('already exists');
        try {
            $svc->generate('2026-11');
        } finally {
            $svc->approve($run->fresh());
            $this->assertSame(2000.0, (float) $tracked->advances()->first()->remaining);
            $net = (float) $run->fresh()->total_net;
            $this->assertEqualsWithDelta($net, $this->bal('salary_payable'), 0.01);
            $this->assertEqualsWithDelta(30000 + 30000 + 1923.08 + 500 - 2000, $this->bal('salaries'), 0.01);
            $svc->pay($run->fresh());
            $this->assertSame(0.0, $this->bal('salary_payable'));
            $this->assertSame('paid', $run->fresh()->status);
        }
    }

    public function test_admin_pages_payslip_print_and_my_hr(): void
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_ORDER_STAFF);
        $e = $this->emp(['user_id' => $u->id]);
        $run = app(PayrollService::class)->generate(now()->format('Y-m'), $this->admin);
        $slip = $run->payslips->first();

        $this->actingAs($this->admin);
        foreach ([EmployeeResource::getUrl(), EmployeeResource::getUrl('create'), EmployeeResource::getUrl('edit', ['record' => $e]), AttendanceSheet::getUrl(),
            LeaveRequestResource::getUrl(), PayrollRunResource::getUrl(), PayrollRunResource::getUrl('view', ['record' => $run]), SalaryAdvanceResource::getUrl(),
            HolidayResource::getUrl(), LeaveTypeResource::getUrl(), DepartmentResource::getUrl(), route('admin.print', ['type' => 'payroll', 'id' => $run->id])] as $url) {
            $this->get($url)->assertOk();
        }

        // কর্মী নিজে: My HR আছে; draft payslip দেখতে পারে না, approve হলে পারে; অন্যের payroll নয়
        $this->actingAs($u);
        $this->get(MyHr::getUrl())->assertOk()->assertSee('Check in');
        $this->get(route('admin.print', ['type' => 'payslip', 'id' => $slip->id]))->assertForbidden();
        app(PayrollService::class)->approve($run->fresh());
        $this->get(route('admin.print', ['type' => 'payslip', 'id' => $slip->id]))->assertOk()->assertSee('PAYSLIP');
        $this->get(route('admin.print', ['type' => 'payroll', 'id' => $run->id]))->assertForbidden();
        $this->get(EmployeeResource::getUrl())->assertForbidden();
    }
}
