<?php

namespace Tests\Feature;

use App\Filament\Pages\AttendanceSheet;
use App\Filament\Pages\CommissionPage;
use App\Filament\Pages\MyHr;
use App\Filament\Pages\ShiftRosterPage;
use App\Filament\Resources\EmployeeResource\Pages\EditEmployee;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;
use App\Filament\Resources\PayrollRunResource\Pages\ViewPayrollRun;
use App\Filament\Resources\ShiftResource;
use App\Filament\Resources\ShiftResource\Pages\ManageShifts;
use App\Jobs\SendPayslipSms;
use App\Models\Attendance;
use App\Models\AttendanceDevice;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\ReturnRequest;
use App\Models\SalaryChange;
use App\Models\Shift;
use App\Models\ShiftRoster;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Hrm\Biometric;
use App\Services\Hrm\Commissions;
use App\Services\Hrm\HrService;
use App\Services\Hrm\PayrollService;
use App\Services\Hrm\Roster;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** v1.47.0 (plan.md §১৪.ট-১০/১১/১২): শিফট রোস্টার, বিক্রির কমিশন, লেটে কাটা, বেতন বৃদ্ধির ইতিহাস, পে স্লিপ SMS */
class HrRosterCommissionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private SettingsRepository $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($this->admin);
        $this->s = app(SettingsRepository::class);
        $this->s->set('general.office_start', '09:00');
        $this->s->set('general.office_end', '18:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function emp(array $over = []): Employee
    {
        return Employee::create($over + ['employee_code' => Employee::nextCode(), 'name' => 'Rahim', 'joining_date' => '2026-01-01',
            'basic_salary' => 20000, 'house_rent' => 8000, 'medical' => 1000, 'conveyance' => 1000]);
    }

    private function rosterOn(): Roster
    {
        $this->s->set(Roster::SETTING, '1');
        app(Roster::class)->flush();

        return app(Roster::class);
    }

    private function order(User $by, float $subtotal, string $at, array $over = []): Order
    {
        $c = Customer::firstOrCreate(['phone' => '01711000000'], ['name' => 'Buyer']);

        return Order::create($over + ['order_no' => 'T'.uniqid(), 'customer_id' => $c->id, 'name' => 'Buyer', 'phone' => $c->phone, 'address' => 'Dhaka', 'source' => 'pos',
            'status' => Order::DELIVERED, 'subtotal' => $subtotal, 'discount' => 0, 'delivery_charge' => 0, 'total' => $subtotal, 'cod_amount' => 0,
            'created_by' => $by->id, 'delivered_at' => $at]);
    }

    private function seller(): array
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_CASHIER);

        return [$u, $this->emp(['name' => 'Seller', 'user_id' => $u->id])];
    }

    // ---------------------------------------------------------------- রোস্টার

    public function test_shift_of_the_day_decides_late_early_and_overtime(): void
    {
        $e = $this->emp();
        $shift = Shift::create(['name' => 'Evening', 'start_time' => '14:00', 'end_time' => '22:00', 'late_grace' => 10, 'early_grace' => 5]);
        ShiftRoster::create(['employee_id' => $e->id, 'date' => '2026-11-10', 'shift_id' => $shift->id]);

        // সেটিং বন্ধ: রোস্টার থাকলেও সাধারণ সময়
        $this->assertNull(HrService::shiftOf($e->id, '2026-11-10'));
        $this->rosterOn();
        $sh = HrService::shiftOf($e->id, '2026-11-10');
        $this->assertSame('Evening', $sh->name);
        $this->assertSame([0, 11, 0, 6, 60], [
            HrService::lateMinutes('14:10', $sh), HrService::lateMinutes('14:11', $sh),
            HrService::earlyMinutes('21:55', '2026-11-10', $sh), HrService::earlyMinutes('21:54', '2026-11-10', $sh), HrService::overtimeMinutes('23:00', $sh),
        ]);
        // রোস্টারে নেই এমন দিন: আগের সাধারণ সময় (৯টা + ১৫ মি)
        $this->assertNull(HrService::shiftOf($e->id, '2026-11-11'));
        $this->assertSame(301, HrService::lateMinutes('14:01', HrService::shiftOf($e->id, '2026-11-11')));
        $this->assertSame(0, HrService::lateMinutes('23:00', Shift::offDay()));
    }

    public function test_working_days_follow_the_roster_so_an_off_day_is_not_absence(): void
    {
        $a = $this->emp(['name' => 'A']);
        $b = $this->emp(['name' => 'B']);
        $shift = Shift::create(['name' => 'Day', 'start_time' => '09:00', 'end_time' => '18:00']);
        $this->rosterOn();
        $hr = app(HrService::class);
        // নভেম্বর ২০২৬: সাধারণ ২৬ দিন (শুক্রবার বাদ). A শুক্রবার ৬ তারিখে কাজ, সোমবার ৯ তারিখে Off
        app(Roster::class)->set($a, '2026-11-06', (string) $shift->id);
        app(Roster::class)->set($a, '2026-11-09', 'off');
        $da = $hr->workingDates('2026-11-01', '2026-11-30', $a);
        $this->assertContains('2026-11-06', $da);
        $this->assertNotContains('2026-11-09', $da);
        $this->assertSame($hr->workingDates('2026-11-01', '2026-11-30'), $hr->workingDates('2026-11-01', '2026-11-30', $b));

        foreach ($da as $d) {
            $hr->mark($a, $d, 'present', '09:00', '18:00');
        }
        $p = app(PayrollService::class)->generate('2026-11')->payslips->firstWhere('employee_id', $a->id);
        $this->assertSame([0.0, 30000.0], [(float) $p->absent_days, (float) $p->net]);
    }

    public function test_night_shift_punches_belong_to_the_day_the_shift_started(): void
    {
        Modules::save(['biometric' => true]);
        $e = $this->emp(['device_user_id' => '7']);
        $night = Shift::create(['name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00', 'late_grace' => 10]);
        $dev = AttendanceDevice::create(['name' => 'Gate', 'serial_no' => 'X1']);
        $row = fn ($at) => ['pin' => '7', 'at' => $at, 'state' => 0, 'verify' => 1];
        // আগে পাঞ্চ এসেছে, রোস্টার পরে বসল
        app(Biometric::class)->store($dev, [$row('2026-11-10 22:20:00'), $row('2026-11-11 02:00:00'), $row('2026-11-11 02:30:00'), $row('2026-11-11 05:30:00')]);
        $this->assertSame(2, Attendance::count());

        $this->rosterOn()->set($e, '2026-11-10', (string) $night->id);
        $this->assertSame(1, Attendance::count());
        $a = Attendance::first();
        $this->assertSame(['2026-11-10', '22:20:00', '05:30:00', 'late'], [$a->date->toDateString(), $a->check_in, $a->check_out, $a->status]);
        $sh = HrService::shiftOf($e->id, $a->date);
        $this->assertSame([20, 30, 0], [HrService::lateMinutes($a->check_in, $sh), HrService::earlyMinutes($a->check_out, $a->date, $sh), HrService::overtimeMinutes($a->check_out, $sh)]);
        $this->assertSame(60, HrService::overtimeMinutes('07:00', $sh));
        $p = Biometric::dayPunches([$e->id], '2026-11-10')[$e->id];
        $this->assertSame(['22:20', '02:00', '02:30', '05:30'], $p);
        $this->assertSame(30, Biometric::awayMinutes($p));

        // পরদিন আবার রাতের শিফট: নতুন পাঞ্চ ঠিক দিনে
        app(Roster::class)->set($e, '2026-11-11', (string) $night->id);
        app(Biometric::class)->store($dev, [$row('2026-11-11 21:55:00'), $row('2026-11-12 06:05:00')]);
        $b = Attendance::whereDate('date', '2026-11-11')->first();
        $this->assertSame(['21:55:00', '06:05:00', 'present'], [$b->check_in, $b->check_out, $b->status]);
        $this->assertSame(2, Attendance::count());

        // রোস্টার তুলে দিলে আবার সাধারণ দিন
        app(Roster::class)->set($e, '2026-11-10', '');
        app(Roster::class)->set($e, '2026-11-11', '');
        $this->assertSame(3, Attendance::count());
    }

    public function test_self_check_out_in_the_morning_closes_the_night_before(): void
    {
        $e = $this->emp(['user_id' => $this->admin->id]);
        $night = Shift::create(['name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00']);
        $this->rosterOn();
        Carbon::setTestNow('2026-11-10 21:50:00');
        app(Roster::class)->set($e, '2026-11-10', (string) $night->id);
        $hr = app(HrService::class);
        $this->assertSame('present', $hr->selfCheck($this->admin)->status);
        Carbon::setTestNow('2026-11-11 06:10:00');
        $a = $hr->selfCheck($this->admin);
        $this->assertSame([1, '2026-11-10', '06:10:00'], [Attendance::count(), $a->date->toDateString(), $a->check_out]);
        app(Roster::class)->set($e, '2026-11-12', 'off');
        $this->assertNotNull(Livewire::test(MyHr::class)->assertSee('My roster')->instance()->today());
    }

    public function test_roster_page_saves_fills_and_copies_the_week(): void
    {
        Carbon::setTestNow('2026-11-10 12:00:00'); // সপ্তাহ শুরু শনিবার ২০২৬-১১-০৭
        $e = $this->emp();
        $day = Shift::create(['name' => 'Day', 'start_time' => '09:00', 'end_time' => '18:00']);
        $this->assertFalse(ShiftRosterPage::canAccess());
        $this->assertFalse(ShiftResource::canAccess());
        $this->rosterOn();

        $page = Livewire::test(ShiftRosterPage::class)->assertSet('week', '2026-11-07')->assertSee('Rahim')
            ->set("grid.{$e->id}.2026-11-09", (string) $day->id);
        $this->assertDatabaseHas('shift_rosters', ['employee_id' => $e->id, 'shift_id' => $day->id]);

        $page->call('fillWeek', $e->id, (string) $day->id);
        $this->assertSame(7, ShiftRoster::count());
        $this->assertNull(ShiftRoster::whereDate('date', '2026-11-13')->first()->shift_id); // শুক্রবার Off
        // এই সপ্তাহের বাইরের দিন বসানো যায় না
        $page->set("grid.{$e->id}.2026-12-25", (string) $day->id);
        $this->assertSame(7, ShiftRoster::count());

        $page->call('shift', 1)->assertSet('week', '2026-11-14')->callAction('copy', ['replace' => false]);
        $this->assertSame(14, ShiftRoster::count());
        $page->call('fillWeek', $e->id, 'clear');
        $this->assertSame(7, ShiftRoster::count());

        // ব্যবহার হওয়া শিফট মোছা যায় না
        Livewire::test(ManageShifts::class)->assertSuccessful()->callTableAction('delete', $day->id);
        $this->assertDatabaseHas('shifts', ['id' => $day->id]);
        Livewire::test(AttendanceSheet::class, ['date' => '2026-11-10'])->assertSee('Day · 09:00–18:00');

        // Cashier রোস্টার খুলতে পারে না
        [$u] = $this->seller();
        $this->actingAs($u);
        $this->assertFalse(ShiftRosterPage::canAccess());
    }

    // ---------------------------------------------------------------- কমিশন

    public function test_commission_counts_delivered_sales_minus_returns_and_goes_into_payroll(): void
    {
        [$u, $e] = $this->seller();
        $this->s->set(Commissions::SETTING, '1');
        CommissionRule::create(['name' => 'POS 2%', 'type' => 'percent', 'percent' => 2, 'sources' => ['pos']]);
        CommissionRule::create(['name' => 'Target', 'type' => 'target', 'steps' => [['from' => 50000, 'amount' => 1000], ['from' => 100000, 'amount' => 3000], ['from' => 500000, 'amount' => 9000]]]);
        CommissionRule::create(['name' => 'Others', 'percent' => 50, 'employee_ids' => [$e->id + 99]]);
        CommissionRule::create(['name' => 'Off', 'percent' => 50, 'is_active' => false]);

        $this->order($u, 80000, '2026-11-05 12:00', ['discount' => 5000]);                              // ৭৫,০০০
        $this->order($u, 40000, '2026-11-20 12:00', ['source' => 'field']);                              // ৪০,০০০
        $this->order($u, 90000, '2026-11-20 12:00', ['status' => Order::CANCELLED]);                     // বাদ
        $this->order($u, 90000, '2026-10-20 12:00');                                                     // আগের মাস
        $this->order($u, 70000, '2026-11-20 12:00', ['source' => 'website']);                            // ওয়েবসাইট — ধরা হয় না
        $this->order($this->admin, 99999, '2026-11-20 12:00');                                           // অন্যের বিক্রি
        // এ মাসে ডেলিভারি, এ মাসেই পুরো ফেরত → শূন্য
        $back = $this->order($u, 30000, '2026-11-21 12:00', ['status' => Order::RETURNED]);
        OrderStatusHistory::forceCreate(['order_id' => $back->id, 'from_status' => 'delivered', 'to_status' => 'returned', 'created_at' => '2026-11-25 10:00']);
        // আগের মাসের বিক্রির আংশিক ফেরত এ মাসে (ছাড় ১০% → ৯,০০০)
        $old = $this->order($u, 20000, '2026-10-15 12:00', ['discount' => 2000]);
        $rr = ReturnRequest::create(['return_no' => 'RT-1', 'order_id' => $old->id, 'customer_id' => $old->customer_id, 'type' => 'customer', 'status' => 'completed', 'reason' => 'other', 'completed_at' => '2026-11-10 10:00']);
        $rr->items()->create(['product_name' => 'X', 'qty' => 1, 'unit_price' => 10000]);

        $row = app(Commissions::class)->month('2026-11')[$e->id];
        $this->assertSame([145000.0, 39000.0, 106000.0], [$row['sales'], $row['returns'], $row['net']]);
        // POS: ১০৫,০০০ − ৩০,০০০ − ৯,০০০ = ৬৬,০০০ × ২% = ১,৩২০; টার্গেট ১০০,০০০ ধাপ = ৩,০০০
        $this->assertSame(4320.0, $row['amount']);

        $svc = app(PayrollService::class);
        $run = $svc->generate('2026-11', $this->admin);
        $p = $run->payslips->firstWhere('employee_id', $e->id);
        $this->assertSame([4320.0, 34320.0], [(float) $p->commission, (float) $p->net]);
        $this->assertStringContainsString('POS 2%', $p->commission_note);

        // Draft-এ বদলানো যায়; অন্য ঘর বদলালে মুছে যায় না
        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])->assertSee('Commission')
            ->set("edit.{$p->id}.commission", 5000)->set("edit.{$p->id}.other_deduction", 100);
        $this->assertSame([5000.0, 34900.0], [(float) $p->fresh()->commission, (float) $p->fresh()->net]);
        $svc->approve($run->fresh());
        $l = app(Ledger::class);
        $this->assertSame([35000.0, 34900.0], [$l->balance(app(ChartOfAccounts::class)->get('salaries')), $l->balance(app(ChartOfAccounts::class)->get('salary_payable'))]);

        $undo = \Filament\Forms\Components\Repeater::fake();
        Livewire::test(CommissionPage::class, ['month' => '2026-11'])->assertSee('POS 2%')->assertSee('Seller')
            ->callAction('add', ['name' => 'New', 'type' => 'target', 'steps' => [['from' => 1000, 'amount' => 50]], 'sources' => ['pos', 'store', 'field'], 'is_active' => true])->assertHasNoActionErrors();
        $undo();
        $this->assertNull(CommissionRule::where('name', 'New')->first()->sources);
        $this->get(route('admin.print', ['type' => 'payslip', 'id' => $p->id]))->assertOk()->assertSee('Commission');
        $this->get(route('admin.salary-sheet', ['run' => $run->id]))->assertOk()->assertSee('Commission');
    }

    public function test_everything_is_off_by_default_and_payroll_is_unchanged(): void
    {
        [$u, $e] = $this->seller();
        CommissionRule::create(['name' => 'P', 'percent' => 10]);
        $this->order($u, 50000, '2026-11-05 12:00');
        foreach (app(HrService::class)->workingDates('2026-11-01', '2026-11-30') as $d) {
            app(HrService::class)->mark($e, $d, 'late', '11:00', '18:00');
        }
        $p = app(PayrollService::class)->generate('2026-11')->payslips->firstWhere('employee_id', $e->id);
        $this->assertSame([0.0, 0.0, 30000.0], [(float) $p->commission, (float) $p->late_deduction, (float) $p->net]);
        $this->assertFalse(CommissionPage::canAccess());
        $this->assertFalse(SendPayslipSms::on());
    }

    // ---------------------------------------------------------------- লেটে কাটা, ইতিহাস, SMS

    public function test_every_n_lates_cut_one_day_of_pay(): void
    {
        $this->s->set('general.late_cut_every', '3');
        $e = $this->emp();
        $dates = app(HrService::class)->workingDates('2026-11-01', '2026-11-30');
        foreach ($dates as $i => $d) {
            // ৭ দিন লেট: ৪টা সময় ধরে (present লেখা থাকলেও), ৩টা হাতে Late; অর্ধদিবসের দেরি ধরা হয় না
            $i < 4 ? app(HrService::class)->mark($e, $d, 'present', '09:30', '18:00')
                : app(HrService::class)->mark($e, $d, $i < 7 ? 'late' : 'present', $i < 7 ? null : '09:00', '18:00');
        }
        $run = app(PayrollService::class)->generate('2026-11');
        $p = $run->payslips->first();
        $this->assertSame([7, 2000.0, 28000.0, 2000.0], [$p->late_count, (float) $p->late_deduction, (float) $p->net, $p->deductions()]); // ৭÷৩=২ দিন × ১,০০০
        app(PayrollService::class)->approve($run->fresh());
        $this->assertSame(28000.0, app(Ledger::class)->balance(app(ChartOfAccounts::class)->get('salaries')));
        $this->get(route('admin.print', ['type' => 'payslip', 'id' => $p->id]))->assertOk()->assertSee('Late (7 days)');
    }

    public function test_salary_changes_are_kept_with_date_and_reason(): void
    {
        $e = $this->emp();
        $e->update(['name' => 'Rahim Uddin']);
        $this->assertSame(0, SalaryChange::count());

        Livewire::test(EditEmployee::class, ['record' => $e->id])
            ->fillForm(['basic_salary' => 23000])->fillForm(['salary_from' => '2026-12-01', 'salary_reason' => 'Yearly increment'])->call('save')->assertHasNoFormErrors();
        $c = SalaryChange::first();
        $this->assertSame(['2026-12-01', 20000.0, 23000.0, 30000.0, 33000.0, 'Yearly increment', $this->admin->id, 10.0],
            [$c->changed_on->toDateString(), (float) $c->old_basic, (float) $c->new_basic, (float) $c->old_gross, (float) $c->new_gross, $c->reason, $c->created_by, $c->percent()]);

        Livewire::test(ViewEmployee::class, ['record' => $e->id])
            ->callAction('raise', ['basic_salary' => 23000, 'house_rent' => 9000, 'medical' => 1000, 'conveyance' => 1000, 'other_allowance' => 0, 'salary_from' => '2026-12-15', 'salary_reason' => 'Promotion'])
            ->assertHasNoActionErrors()->assertSet('tab', 'history')->assertSee('Promotion')->assertSee('Yearly increment');
        $this->assertSame([2, 34000.0], [SalaryChange::count(), $e->fresh()->grossSalary()]);

        // বেতন দেখার অনুমতি না থাকলে ট্যাবও নেই
        [$u] = $this->seller();
        $this->actingAs($u);
        $this->assertFalse((new ViewEmployee)->canSeePay());
    }

    public function test_salary_payment_sends_sms_only_when_turned_on(): void
    {
        Queue::fake();
        $e = $this->emp(['phone' => '01711000001']);
        $svc = app(PayrollService::class);
        $run = $svc->generate('2026-11');
        $svc->approve($run->fresh());
        $p = $run->payslips->first();
        $svc->payOne($p, 10000);
        Queue::assertNotPushed(SendPayslipSms::class);

        $this->s->set(SendPayslipSms::SETTING, '1');
        $pay = $svc->payOne($p, 5000, ['method' => 'bkash', 'paid_on' => '2026-12-01']);
        Queue::assertPushed(SendPayslipSms::class, 1);
        $text = SendPayslipSms::text($pay->load('payslip.run'));
        $this->assertStringContainsString('Tk 5,000', $text);
        $this->assertStringContainsString('Still due Tk 15,000', $text);

        Http::fake(['*' => Http::response(['response_code' => 202, 'message_id' => 1])]);
        app()->call([new SendPayslipSms($pay->id), 'handle']);
        $this->assertDatabaseHas('notification_logs', ['template_key' => 'payslip', 'phone' => '01711000001']);
        $this->assertSame(1, NotificationLog::count());
    }
}
