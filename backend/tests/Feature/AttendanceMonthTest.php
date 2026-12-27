<?php

namespace Tests\Feature;

use App\Filament\Pages\AttendanceSheet;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Hrm\AttendanceMonth;
use App\Services\Hrm\HrService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** মালিক 2026-12-27: Attendance-এ ফিল্টার আর মাসের রিপোর্ট */
class AttendanceMonthTest extends TestCase
{
    use RefreshDatabase;

    private Employee $rahim;

    private Employee $karim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00'); // রবিবার; শুক্রবার (৪, ১১, ১৮) সাপ্তাহিক ছুটি
        $this->seed(RolesSeeder::class);
        $sales = Department::create(['name' => 'Sales']);
        $store = Department::create(['name' => 'Store']);
        $e = fn (string $n, array $o) => Employee::create($o + ['employee_code' => Employee::nextCode(), 'name' => $n, 'joining_date' => '2026-01-01', 'basic_salary' => 20000]);
        $this->rahim = $e('Rahim', ['department_id' => $sales->id, 'phone' => '01711000001']);
        $this->karim = $e('Karim', ['department_id' => $store->id, 'joining_date' => '2026-12-14']);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_active' => true]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);

        $hr = app(HrService::class);
        $hr->mark($this->rahim, '2026-12-01', 'present', '10:00', '18:00');  // ঠিক সময়
        $hr->mark($this->rahim, '2026-12-02', 'present', '10:40', '18:30');  // দেরি ৪০ মিনিট
        $hr->mark($this->rahim, '2026-12-03', 'present', '09:55', '16:00');  // আগে বের
        $hr->mark($this->rahim, '2026-12-05', 'half_day', '10:00', '14:00');
        $hr->mark($this->rahim, '2026-12-06', 'absent');
        Holiday::create(['date' => '2026-12-16', 'name' => 'Victory Day']);
        $l = LeaveRequest::create(['employee_id' => $this->rahim->id, 'leave_type_id' => LeaveType::create(['name' => 'Casual', 'days_per_year' => 10, 'is_paid' => true])->id,
            'from_date' => '2026-12-07', 'to_date' => '2026-12-08', 'days' => 2]);
        $hr->decideLeave($l, true);
        $hr->mark($this->karim, '2026-12-20', 'late', '11:00');
    }

    public function test_month_totals_and_day_codes(): void
    {
        $r = app(AttendanceMonth::class)->build('2026-12', AttendanceMonth::staff('2026-12-01', '2026-12-31')->get())['rows'];
        $a = $r[$this->rahim->id];
        $this->assertSame([3.5, 1, 1, 1, 1, 2], [$a['sum']['present'], $a['sum']['late'], $a['sum']['early'], $a['sum']['half_day'], $a['sum']['absent'], $a['sum']['leave']]);
        $this->assertSame(480 + 470 + 365 + 240, $a['sum']['minutes']);
        $code = fn (string $d) => $a['cells']["2026-12-$d"]['code'];
        $this->assertSame(['present', 'late', 'present', 'off', 'half_day', 'absent', 'leave', 'none', 'holiday', 'none', 'blank', 'blank'],
            array_map($code, ['01', '02', '03', '04', '05', '06', '07', '09', '16', '19', '20', '31'])); // আজ আর সামনের দিন খালি
        // ৯, ১০, ১২–১৫, ১৭, ১৯ = ৮ কাজের দিন কিছু লেখা নেই
        $this->assertSame(8, $a['sum']['none']);
        // দেরির গোনা বেতনের সাথে এক
        $this->assertSame(HrService::lateDays(Attendance::where('employee_id', $this->rahim->id)->get()), $a['sum']['late']);

        // মাসের মাঝে যোগ দেয়া: আগের দিন খালি, অনুপস্থিত নয়
        $k = $r[$this->karim->id];
        $this->assertSame('blank', $k['cells']['2026-12-10']['code']);
        $this->assertSame(['none', 'late'], [$k['cells']['2026-12-14']['code'], $k['cells']['2026-12-20']['code']]);
        // চাকরিতে আসার আগের মাসে নেই
        $this->assertCount(1, AttendanceMonth::staff('2026-11-01', '2026-11-30')->get());
    }

    public function test_daily_filters(): void
    {
        $sales = (string) $this->rahim->department_id;
        Livewire::test(AttendanceSheet::class, ['date' => '2026-12-20'])->assertSee('Rahim')->assertSee('Karim')
            ->set('show', 'late')->assertSee('Karim')->assertDontSee('Rahim')
            ->set('show', 'none')->assertSee('Rahim')->assertDontSee('Karim')
            ->call('clearFilters')->set('dept', $sales)->assertSee('Rahim')->assertDontSee('Karim')
            ->call('clearFilters')->set('q', '01711000001')->assertSee('Rahim')->assertDontSee('Karim')
            ->set('q', 'nobody')->assertSee('No staff match this filter.');

        // ফিল্টার থাকলে "Mark everyone present" শুধু তালিকার লোকদের
        Livewire::test(AttendanceSheet::class, ['date' => '2026-12-17'])->set('dept', $sales)->callAction('allPresent');
        $this->assertSame([$this->rahim->id], Attendance::whereDate('date', '2026-12-17')->pluck('employee_id')->all());
        // ফিল্টার করা অবস্থায় বদলালেও ঠিক লোকের হাজিরা বদলায়
        Livewire::test(AttendanceSheet::class, ['date' => '2026-12-19'])->set('q', 'Karim')->set("rows.{$this->karim->id}.status", 'absent');
        $this->assertSame(['absent'], Attendance::whereDate('date', '2026-12-19')->pluck('status')->all());
    }

    public function test_monthly_tab_person_detail_print_and_excel(): void
    {
        $t = Livewire::test(AttendanceSheet::class, ['date' => '2026-12-20'])->call('open', 'month')->assertSet('month', '2026-12')
            ->assertSee('Rahim')->assertSee('Karim')->assertActionVisible('printMonth')->assertActionHidden('allPresent')
            ->set('person', $this->rahim->id)->assertSee('40 min')->assertSee('Victory Day')->assertSee('Casual');
        $t->call('goDay', '2026-12-02')->assertSet('tab', 'day')->assertSet('date', '2026-12-02');
        Livewire::test(AttendanceSheet::class)->call('open', 'month')->call('moveMonth', 1)->assertSet('month', '2027-01')->set('month', 'rubbish')->assertSet('month', '2026-12');

        $this->get(AttendanceSheet::getUrl(['tab' => 'month', 'month' => '2026-12', 'date' => 'rubbish']))->assertOk()->assertSee('Monthly report');
        $this->get('/admin/hr/attendance-month?month=2026-12&q=Rahim')->assertOk()->assertSee('December 2026')->assertSee('Rahim')->assertDontSee('Karim');
        $x = $this->get('/admin/hr/attendance-month?month=2026-12&dept='.$this->karim->department_id.'&format=xlsx')->assertOk();
        $f = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($f, $x->streamedContent());
        $z = new \ZipArchive;
        $this->assertTrue($z->open($f) === true);
        $xml = $z->getFromName('xl/worksheets/sheet1.xml');
        $z->close();
        unlink($f);
        $this->assertStringContainsString('Karim', $xml);
        $this->assertStringNotContainsString('Rahim', $xml);
        $this->assertStringContainsString('L 11:00', $xml);
    }

    public function test_report_needs_the_attendance_permission(): void
    {
        Role::create(['name' => 'Buyer', 'guard_name' => 'web'])->givePermissionTo('purchases.view');
        $u = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_active' => true]);
        $u->assignRole('Buyer');
        $this->actingAs($u)->get('/admin/hr/attendance-month')->assertForbidden();
        auth()->logout();
        $this->get('/admin/hr/attendance-month')->assertRedirect();
    }
}
