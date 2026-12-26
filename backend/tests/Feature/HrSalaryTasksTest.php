<?php

namespace Tests\Feature;

use App\Filament\Pages\MyHr;
use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;
use App\Filament\Resources\PayrollRunResource;
use App\Filament\Resources\PayrollRunResource\Pages\ViewPayrollRun;
use App\Filament\Resources\StaffTaskResource;
use App\Filament\Resources\StaffTaskResource\Pages\ManageStaffTasks;
use App\Models\Employee;
use App\Models\SalaryPayment;
use App\Models\StaffTask;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Hrm\HrService;
use App\Services\Hrm\PayrollService;
use App\Services\Hrm\TaskService;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** v1.43.0 — আলাদা/আংশিক বেতন, উৎসব বোনাস, অটো ওভারটাইম, স্যালারি শিট, স্টাফ প্রোফাইল, Tasks */
class HrSalaryTasksTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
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

    public function test_pay_one_staff_in_parts_then_month_becomes_paid(): void
    {
        $a = $this->emp(['name' => 'A']);
        $b = $this->emp(['name' => 'B', 'salary_method' => 'bkash']);
        $svc = app(PayrollService::class);
        $run = $svc->generate('2026-11', $this->admin);
        $pa = $run->payslips->firstWhere('employee_id', $a->id);
        $pb = $run->payslips->firstWhere('employee_id', $b->id);

        // Draft-এ টাকা দেয়া যায় না
        try {
            $svc->payOne($pa, 1000);
            $this->fail('Draft payroll was paid');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Approve', $e->getMessage());
        }
        $svc->approve($run->fresh());
        $this->assertSame(60000.0, $this->bal('salary_payable'));

        $svc->payOne($pa, 10000, ['method' => 'cash', 'paid_on' => '2026-12-01'], $this->admin);
        $pa->refresh();
        $this->assertSame([10000.0, 20000.0, 'partly'], [(float) $pa->paid_amount, $pa->due(), $pa->payState()]);
        $this->assertSame(50000.0, $this->bal('salary_payable'));
        $this->assertSame('approved', $run->fresh()->status);

        // বাকির বেশি দেয়া যায় না
        try {
            $svc->payOne($pa, 25000);
            $this->fail('Overpaid');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('due', $e->getMessage());
        }

        $svc->payOne($pa, 20000, [], $this->admin);
        $this->assertSame('paid', $pa->fresh()->payState());
        $this->assertSame('approved', $run->fresh()->status); // B এখনো বাকি

        // বাকি সবাইকে একসাথে — শুধু B-র বাকিটা
        $svc->pay($run->fresh(), null, [], $this->admin);
        $this->assertSame('paid', $run->fresh()->status);
        $this->assertSame(0.0, $this->bal('salary_payable'));
        $this->assertSame(['cash', 'cash', 'bkash'], SalaryPayment::orderBy('id')->pluck('method')->all());
        $this->assertSame(30000.0, (float) $pb->fresh()->paid_amount);
        $this->assertEquals(['paid_staff' => 2, 'due' => 0.0], array_intersect_key($svc->summary($run->fresh()), ['paid_staff' => 1, 'due' => 1]));
    }

    public function test_festival_bonus_by_percent_and_service_length(): void
    {
        $old = $this->emp(['name' => 'Old', 'joining_date' => '2025-01-01']);
        $new = $this->emp(['name' => 'New', 'joining_date' => '2026-10-01']);
        $svc = app(PayrollService::class);
        $run = $svc->generate('2026-11', $this->admin);

        $this->assertSame(1, $svc->festivalBonus($run, 50, 'basic', 6, 'Eid-ul-Fitr bonus'));
        $po = $run->payslips()->where('employee_id', $old->id)->first();
        $pn = $run->payslips()->where('employee_id', $new->id)->first();
        $this->assertSame([10000.0, 0.0], [(float) $po->bonus, (float) $pn->bonus]);
        $this->assertSame('Eid-ul-Fitr bonus (50% of basic)', $po->bonus_note);
        $this->assertSame(40000.0, (float) $po->net);

        $this->assertSame(2, $svc->festivalBonus($run, 100, 'gross'));
        $this->assertSame(30000.0, (float) $run->payslips()->where('employee_id', $new->id)->value('bonus'));
        $this->assertSame(120000.0, (float) $run->fresh()->total_net); // দুজনেরই ৩০০০০ বেতন + ৩০০০০ বোনাস

        $svc->approve($run->fresh());
        $this->expectExceptionMessage('draft');
        $svc->festivalBonus($run->fresh(), 50);
    }

    public function test_overtime_comes_from_attendance_when_turned_on(): void
    {
        $s = app(SettingsRepository::class);
        $s->set('general.office_end', '18:00');
        $s->set('general.overtime_min', '30');
        $e = $this->emp();
        $hr = app(HrService::class);
        $hr->mark($e, '2026-11-02', 'present', '10:00', '20:10'); // ২ ঘণ্টা ১০ মিনিট
        $hr->mark($e, '2026-11-03', 'present', '10:00', '18:20'); // ৩০ মিনিটের কম — নয়
        $hr->mark($e, '2026-11-04', 'late', '10:30', '19:00');    // ১ ঘণ্টা

        $this->assertSame(0.0, (float) app(PayrollService::class)->generate('2026-11')->payslips->first()->overtime_hours); // বন্ধ
        \App\Models\PayrollRun::query()->delete();

        $s->set('general.overtime_auto', '1');
        $this->assertSame(3.0, HrService::overtimeHours($e->attendances()->get()));       // ৩ ঘণ্টা ১০ মি → আধা ঘণ্টায় নিচে
        $p = app(PayrollService::class)->generate('2026-11')->payslips->first();
        $this->assertSame(3.0, (float) $p->overtime_hours);
        $this->assertEqualsWithDelta(20000 / 208 * 2 * 3, (float) $p->overtime_amount, 0.01);
    }

    public function test_salary_sheet_print_excel_and_payroll_page_pay_button(): void
    {
        $e = $this->emp(['salary_method' => 'bkash', 'salary_account' => '01711000000']);
        $svc = app(PayrollService::class);
        $run = $svc->generate('2026-11', $this->admin);
        $svc->approve($run->fresh());
        $this->actingAs($this->admin);

        $this->get(route('admin.salary-sheet', ['run' => $run->id]))->assertOk()->assertSee('SALARY SHEET')->assertSee('bKash payment list')->assertSee('01711000000');
        $this->get(route('admin.salary-sheet', ['run' => $run->id, 'format' => 'xlsx']))->assertOk()->assertDownload('salary-sheet-2026-11.xlsx');
        $this->get(route('admin.salary-sheet', ['run' => $run->id, 'format' => 'csv']))->assertOk();

        $slip = $run->payslips->first();
        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])->assertSee('Due')
            ->callAction('payOne', ['amount' => 5000, 'paid_on' => '2026-12-01', 'method' => 'bkash', 'reference' => 'TRX1'], ['payslip' => $slip->id])
            ->assertHasNoActionErrors();
        $this->assertSame(5000.0, (float) $slip->fresh()->paid_amount);
        $this->get(route('admin.print', ['type' => 'payslip', 'id' => $slip->id]))->assertOk()->assertSee('TRX1')->assertSee('Partly paid');
        $this->get(PayrollRunResource::getUrl())->assertOk()->assertSee('Partly paid');

        // পার্মিশন ছাড়া স্যালারি শিট নয়
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($staff)->get(route('admin.salary-sheet', ['run' => $run->id]))->assertForbidden();
    }

    public function test_employee_profile_tabs(): void
    {
        $e = $this->emp();
        app(HrService::class)->mark($e, now()->startOfMonth()->toDateString(), 'present', '10:00', '18:00');
        $svc = app(PayrollService::class);
        $run = $svc->generate(now()->subMonth()->format('Y-m'), $this->admin);
        $svc->approve($run->fresh());
        $svc->payOne($run->payslips->first(), 1234, ['reference' => 'PAYREF'], $this->admin);
        app(TaskService::class)->create(['title' => 'Count the stock', 'employee_id' => $e->id, 'due_date' => now()->subDay()->toDateString()], $this->admin);

        $this->actingAs($this->admin);
        $this->get(EmployeeResource::getUrl('view', ['record' => $e]))->assertOk()->assertSee('Rahim')->assertSee('Count the stock')->assertSee('Leave balance');
        foreach (['attendance' => 'Late in', 'leave' => 'Leave this year', 'salary' => 'PAYREF', 'advances' => 'No advances', 'tasks' => 'Overdue'] as $tab => $text) {
            Livewire::test(ViewEmployee::class, ['record' => $e->id])->call('setTab', $tab)->assertSee($text);
        }

        // Payroll পার্মিশন না থাকলে বেতনের ট্যাব নেই
        $mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $mgr->assignRole(User::ROLE_ORDER_STAFF);
        $mgr->givePermissionTo('employees.view');
        $this->actingAs($mgr);
        Livewire::test(ViewEmployee::class, ['record' => $e->id])->assertDontSee('Salary &amp; payslips', false)->call('setTab', 'salary')->assertSet('tab', 'overview');
    }

    public function test_tasks_history_status_and_my_hr(): void
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_ORDER_STAFF);
        $e = $this->emp(['user_id' => $u->id]);
        $this->actingAs($this->admin);

        Livewire::test(ManageStaffTasks::class)->callAction('create', ['title' => 'Pack Eid orders', 'employee_id' => $e->id, 'priority' => 'high', 'due_date' => now()->addDays(2)->toDateString()])
            ->assertHasNoActionErrors();
        $t = StaffTask::firstOrFail();
        $this->assertSame(['todo', $this->admin->id], [$t->status, $t->assigned_by]);
        $this->assertSame(1, $u->notifications()->count()); // কর্মী নোটিফিকেশন পেল
        $this->get(StaffTaskResource::getUrl())->assertOk()->assertSee('Pack Eid orders');
        $this->get(StaffTaskResource::getUrl('view', ['record' => $t]))->assertOk()->assertSee('Gave this task');

        // কর্মী My HR থেকে স্ট্যাটাস আর মন্তব্য
        $this->actingAs($u);
        $this->get(MyHr::getUrl())->assertOk()->assertSee('My tasks')->assertSee('Pack Eid orders');
        Livewire::test(MyHr::class)->call('setTaskStatus', $t->id, 'in_progress')->call('setTaskStatus', $t->id, 'cancelled')
            ->callAction('task', ['body' => 'Half packed'], ['id' => $t->id]);
        $this->assertSame('in_progress', $t->fresh()->status); // বাতিল কর্মী করতে পারে না
        Livewire::test(MyHr::class)->call('setTaskStatus', $t->id, 'done');
        $t->refresh();
        $this->assertSame('done', $t->status);
        $this->assertNotNull($t->completed_at);
        $this->assertSame(['created', 'status', 'comment', 'status'], $t->events()->pluck('type')->all());
        $this->assertSame(2, $this->admin->notifications()->count()); // যিনি কাজ দিয়েছেন তিনি জানলেন
        // কর্মী অন্যের কাজ বা Tasks পেজ খুলতে পারে না
        $this->get(StaffTaskResource::getUrl())->assertForbidden();

        // ইতিহাস: রিঅ্যাসাইন
        $other = $this->emp(['name' => 'Karim']);
        app(TaskService::class)->update($t->fresh(), ['employee_id' => $other->id], $this->admin);
        $this->assertSame('reassigned', $t->events()->pluck('type')->last());
        $this->assertSame(0, StaffTask::overdue()->count());
    }
}
