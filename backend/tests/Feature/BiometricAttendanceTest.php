<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceDevice;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\User;
use App\Services\Hrm\Biometric;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** মডিউল biometric (2026-12-24): ZKTeco ADMS push + USB ফাইল → হাজিরা */
class BiometricAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceDevice $device;
    private Employee $emp;

    protected function setUp(): void
    {
        parent::setUp();
        Modules::save(['hrm' => true, 'biometric' => true]);
        app(SettingsRepository::class)->set('general.office_start', '10:00');
        $this->device = AttendanceDevice::create(['name' => 'Office door', 'serial_no' => 'PAS4262600065']);
        $this->emp = Employee::create(['employee_code' => 'EMP-0001', 'name' => 'Rahim', 'device_user_id' => '5', 'joining_date' => '2026-01-01']);
    }

    private function push(string $body, string $sn = 'PAS4262600065')
    {
        return $this->call('POST', '/iclock/cdata?SN='.$sn.'&table=ATTLOG&Stamp=777', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $body);
    }

    public function test_handshake_returns_options_and_marks_machine_online(): void
    {
        $r = $this->get('/iclock/cdata?SN=PAS4262600065&options=all&pushver=2.4.1');
        $r->assertOk();
        $this->assertStringContainsString('GET OPTION FROM: PAS4262600065', $r->getContent());
        $this->assertStringContainsString('ATTLOGStamp=None', $r->getContent());
        $this->assertTrue($this->device->fresh()->isOnline());
        $this->get('/iclock/getrequest?SN=PAS4262600065')->assertOk()->assertSee('OK');
        $this->post('/iclock/devicecmd?SN=PAS4262600065')->assertOk();
    }

    public function test_punches_become_attendance_first_in_last_out_and_late(): void
    {
        $body = "5\t2026-12-24 10:20:11\t0\t1\t0\t0\n5\t2026-12-24 13:00:00\t1\t1\n5\t2026-12-24 18:05:40\t1\t1\n99\t2026-12-24 09:00:00\t0\t1\n";
        $this->push($body)->assertOk()->assertSee('OK: 4');

        $a = Attendance::where('employee_id', $this->emp->id)->first();
        $this->assertSame('late', $a->status);
        $this->assertSame('10:20:11', $a->check_in);
        $this->assertSame('18:05:40', $a->check_out);
        $this->assertSame('device', $a->source);
        $this->assertSame('777', $this->device->fresh()->attlog_stamp);

        // একই ডেটা আবার এলে দ্বিগুণ হয় না
        $this->push($body)->assertOk();
        $this->assertSame(4, AttendancePunch::count());

        // অচেনা ID 99 → পরে কর্মীর সাথে জোড়া দিলে হাজিরা তৈরি (সময়মতো = Present)
        $this->assertSame(1, AttendancePunch::whereNull('employee_id')->count());
        $karim = Employee::create(['employee_code' => 'EMP-0002', 'name' => 'Karim', 'joining_date' => '2026-01-01']);
        $karim->update(['device_user_id' => '99']);
        $k = Attendance::where('employee_id', $karim->id)->first();
        $this->assertSame('present', $k->status);
        $this->assertSame('09:00:00', $k->check_in);
        $this->assertNull($k->check_out);
    }

    /** মালিকের উদাহরণ (2026-12-27): 8টায় ঢোকা, মাঝে বাইরে যাওয়া-আসা, 5টায় বের হওয়া */
    public function test_many_punches_first_is_in_last_is_out_middle_is_time_away(): void
    {
        $s = app(SettingsRepository::class);
        $s->set('general.office_start', '08:00');
        $s->set('general.office_end', '17:00');
        $day = "5\t2026-12-24 07:58:00\t0\t1\n5\t2026-12-24 09:00:00\t1\t1\n5\t2026-12-24 09:30:00\t0\t1\n5\t2026-12-24 13:05:00\t1\t1\n5\t2026-12-24 14:00:00\t0\t1\n5\t2026-12-24 17:02:00\t1\t1\n";
        $this->push($day)->assertOk();
        $a = Attendance::where('employee_id', $this->emp->id)->first();
        $this->assertSame(['present', '07:58:00', '17:02:00'], [$a->status, $a->check_in, $a->check_out]);
        $this->assertSame(0, \App\Services\Hrm\HrService::earlyMinutes(substr($a->check_out, 0, 5), $a->date));
        $p = Biometric::dayPunches([$this->emp->id], '2026-12-24')[$this->emp->id];
        $this->assertSame(['07:58', '09:00', '09:30', '13:05', '14:00', '17:02'], $p);
        $this->assertSame(30 + 55, Biometric::awayMinutes($p)); // 9:00–9:30 + 13:05–14:00
        $this->assertSame(30, Biometric::awayMinutes(['08:00', '08:01', '09:00', '09:30', '17:00', '17:02'])); // পরপর দুবার আঙুল = একবার
        $this->assertNull(Biometric::awayMinutes(['08:00', '09:00', '09:30'])); // বিজোড় = বোঝা যায় না

        // পাতায় দেখা যায়: Attendance sheet আর স্টাফ প্রোফাইলের মাস
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $boss = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $boss->assignRole(User::ROLE_SUPER_ADMIN);
        \Livewire\Livewire::actingAs($boss, 'web')->test(\App\Filament\Pages\AttendanceSheet::class, ['date' => '2026-12-24'])->set('date', '2026-12-24')
            ->assertSee('Punches 07:58 · 09:00 · 09:30 · 13:05 · 14:00 · 17:02 · Out of office 1 h 25 min');
        $html = view('filament.partials.employee-month', ['e' => $this->emp, 'rows' => Attendance::where('employee_id', $this->emp->id)->get()])->render();
        $this->assertStringContainsString('Out of office', $html);
        $this->assertStringContainsString('1 h 25 min', $html);

        // 10টায় এসে 3টায় শেষ পাঞ্চ = Late in ২ ঘণ্টা, Early out ২ ঘণ্টা
        $this->push("5\t2026-12-23 10:00:00\t0\t1\n5\t2026-12-23 15:00:00\t1\t1\n")->assertOk();
        $b = Attendance::where('employee_id', $this->emp->id)->whereDate('date', '2026-12-23')->first();
        $this->assertSame('late', $b->status);
        $this->assertSame(120, \App\Services\Hrm\HrService::lateMinutes(substr($b->check_in, 0, 5)));
        $this->assertSame(120, \App\Services\Hrm\HrService::earlyMinutes(substr($b->check_out, 0, 5), $b->date));

        // আজ দুপুর ১টার শেষ পাঞ্চ: অফিস শেষ হয়নি → এখনো Early out নয়; ৫টার পরে দেখলে Early out
        $this->travelTo(now()->setTime(13, 30));
        $this->assertSame(0, \App\Services\Hrm\HrService::earlyMinutes('13:00', today()));
        $this->travelTo(now()->setTime(18, 0));
        $this->assertSame(240, \App\Services\Hrm\HrService::earlyMinutes('13:00', today()));
    }

    public function test_hand_entered_attendance_and_leave_are_not_overwritten(): void
    {
        Attendance::create(['employee_id' => $this->emp->id, 'date' => '2026-12-24', 'status' => 'leave', 'source' => 'manual']);
        $this->push("5\t2026-12-24 09:30:00\t0\t1\n")->assertOk();
        $this->assertSame('leave', Attendance::where('employee_id', $this->emp->id)->first()->status);
    }

    public function test_unknown_or_off_machine_is_ignored_and_module_off_is_404(): void
    {
        $this->push("5\t2026-12-24 09:30:00\t0\t1\n", 'FAKE123')->assertOk();
        $this->assertSame(0, AttendancePunch::count());
        $this->assertArrayHasKey('FAKE123', Biometric::unknownDevices());

        $this->device->update(['is_active' => false]);
        $this->push("5\t2026-12-24 09:30:00\t0\t1\n")->assertOk();
        $this->assertSame(0, AttendancePunch::count());

        Modules::save(['biometric' => false]);
        $this->get('/iclock/cdata?SN=PAS4262600065')->assertNotFound();
        $this->push("5\t2026-12-24 09:30:00\t0\t1\n")->assertNotFound();
    }

    public function test_usb_attlog_file_lines_are_parsed(): void
    {
        $rows = Biometric::parse("        5\t2026-12-24 09:01:02\t1\t1\t0\t0\r\n   12 2026-12-23 18:00:00 1 15\nbad line\n");
        $this->assertCount(2, $rows);
        $this->assertSame(['pin' => '5', 'at' => '2026-12-24 09:01:02', 'state' => 1, 'verify' => 1], $rows[0]);
        $this->assertSame('12', $rows[1]['pin']);
        $this->assertSame(3, app(Biometric::class)->store($this->device, array_merge($rows, [['pin' => '5', 'at' => '2026-12-24 17:00:00', 'state' => 1, 'verify' => 1]]), 'usb'));
        $a = Attendance::where('employee_id', $this->emp->id)->first();
        $this->assertSame(['09:01:02', '17:00:00', 'present'], [$a->check_in, $a->check_out, $a->status]);
    }

    /** নকল ZKTeco মেশিন: উত্তরগুলো আগে থেকেই socket-এ লেখা (ক্লায়েন্ট পাঠায়, তারপর পড়ে) */
    private function fakeMachine(array $punches, string $sn = 'PAS4262600065'): array
    {
        [$client, $machine] = stream_socket_pair(STREAM_PF_INET, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $frame = function (int $cmd, string $data = '', int $session = 1234) {
            $p = pack('v4', $cmd, 0, $session, 1).$data;

            return pack('vvV', 0x5050, 0x7D82, strlen($p)).$p;
        };
        $recs = '';
        foreach ($punches as [$pin, $at, $state]) {
            $recs .= pack('v', (int) $pin).str_pad($pin, 24, "\0").chr(1).pack('V', \App\Services\Hrm\ZkClient::encodeTime($at)).chr($state).str_repeat("\0", 8);
        }
        $buf = pack('V', strlen($recs)).$recs;
        $sizes = str_repeat("\0", 32).pack('V', count($punches)).str_repeat("\0", 44);
        fwrite($machine, implode('', [
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_UNAUTH),          // CONNECT → Comm Key চাই
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_OK),              // AUTH
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_OK, "~SerialNumber={$sn}\0"),
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_OK, $sizes),       // GET_FREE_SIZES
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_OK),              // DISABLEDEVICE
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_OK, "\0".pack('V', strlen($buf))), // PREPARE_BUFFER
            $frame(\App\Services\Hrm\ZkClient::CMD_PREPARE_DATA, pack('V', strlen($buf))), // READ_BUFFER
            $frame(\App\Services\Hrm\ZkClient::CMD_DATA, $buf),
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_OK),
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_OK),              // FREE_DATA
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_OK),              // ENABLEDEVICE
            $frame(\App\Services\Hrm\ZkClient::CMD_ACK_OK),              // EXIT
        ]));

        return [$client, $machine];
    }

    public function test_server_reads_the_machine_over_zk_tcp_with_comm_key(): void
    {
        $this->device->update(['mode' => 'pull', 'host' => '203.0.113.10', 'port' => 4370, 'comm_key' => '123456']);
        [$client, $machine] = $this->fakeMachine([['5', '2026-12-24 09:55:00', 0], ['5', '2026-12-24 17:30:15', 1]]);
        $zk = new \App\Services\Hrm\ZkClient('203.0.113.10', 4370, 123456, 5, fn () => $client);

        $this->assertSame(2, app(Biometric::class)->pull($this->device->fresh(), $zk));

        $a = Attendance::where('employee_id', $this->emp->id)->first();
        $this->assertSame(['09:55:00', '17:30:15', 'present'], [$a->check_in, $a->check_out, $a->status]);
        $d = $this->device->fresh();
        $this->assertNull($d->last_error);
        $this->assertTrue($d->isOnline());
        $this->assertNotSame('123456', \DB::table('attendance_devices')->value('comm_key')); // DB-তে encrypted

        // মেশিনে যা গেছে: দ্বিতীয় প্যাকেট AUTH, তাতে Comm Key-র হিসাব (session 1234)
        stream_set_blocking($machine, false);
        $sent = stream_get_contents($machine);
        $len = unpack('V', substr($sent, 4, 4))[1];
        $second = substr($sent, 8 + $len);
        $this->assertSame(\App\Services\Hrm\ZkClient::CMD_AUTH, unpack('v', substr($second, 8, 2))[1]);
        $this->assertSame(bin2hex(\App\Services\Hrm\ZkClient::commKey(123456, 1234)), bin2hex(substr($second, 16, 4)));
    }

    public function test_wrong_machine_at_the_address_is_an_error_not_data(): void
    {
        $this->device->update(['mode' => 'pull', 'host' => '203.0.113.10']);
        [$client, $machine] = $this->fakeMachine([['5', '2026-12-24 09:55:00', 0]], 'OTHER999'); // $machine খোলা রাখতে হয়
        try {
            app(Biometric::class)->pull($this->device->fresh(), new \App\Services\Hrm\ZkClient('x', 4370, 0, 5, fn () => $client));
            $this->fail('should throw');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('OTHER999', $e->getMessage());
        }
        $this->assertSame(0, AttendancePunch::count());
        $this->assertStringContainsString('OTHER999', $this->device->fresh()->last_error);
    }

    public function test_late_in_and_early_out_minutes_follow_hr_settings(): void
    {
        $hr = \App\Services\Hrm\HrService::class;
        app(SettingsRepository::class)->set('general.office_end', '18:00');
        $this->assertSame(0, $hr::lateMinutes('10:15'));      // ১৫ মিনিট ছাড়
        $this->assertSame(16, $hr::lateMinutes('10:16'));
        $this->assertSame(0, $hr::earlyMinutes('18:00'));
        $this->assertSame(30, $hr::earlyMinutes('17:30'));
        app(SettingsRepository::class)->set('general.late_grace', '5');
        app(SettingsRepository::class)->set('general.early_grace', '10');
        $this->assertSame(6, $hr::lateMinutes('10:06'));
        $this->assertSame(0, $hr::earlyMinutes('17:50'));
        $this->assertSame('1 h 05 min', $hr::minutesLabel(65));

        // মেশিনের পাঞ্চ: 10:06-এ এলে Late, 17:00-এ গেলে Early out ৬০ মিনিট
        $this->push("5\t2026-12-24 10:06:00\t0\t1\n5\t2026-12-24 17:00:00\t1\t1\n")->assertOk();
        $a = Attendance::where('employee_id', $this->emp->id)->first();
        $this->assertSame('late', $a->status);
        $this->assertSame(60, $hr::earlyMinutes($a->check_out));
        $mis = (new \App\Services\Report\MisReport('2026-12-24', '2026-12-24'))->staffAttendance();
        $this->assertStringContainsString('Early out', json_encode($mis));
    }

    public function test_known_zk_values(): void
    {
        // pyzk-এর make_commkey(123456, 1234) আর checksum-এর সাথে মেলানো
        $this->assertSame('267f32fd', bin2hex(\App\Services\Hrm\ZkClient::commKey(123456, 1234)));
        $this->assertSame(64535, \App\Services\Hrm\ZkClient::checksum(pack('v4', 1000, 0, 0, 65534)));
        $this->assertSame('2026-12-24 17:30:15', \App\Services\Hrm\ZkClient::decodeTime(\App\Services\Hrm\ZkClient::encodeTime('2026-12-24 17:30:15')));
    }

    public function test_machines_page_opens_for_super_admin_and_hides_when_module_off(): void
    {
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_active' => true]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get('/admin/hr/attendance-machines')->assertOk()->assertSee('PAS4262600065');
        $this->assertStringContainsString('Attendance machines', $this->get('/admin')->getContent());

        Modules::save(['biometric' => false]);
        $this->assertStringNotContainsString('hr/attendance-machines', $this->get('/admin')->getContent());
        $this->get('/admin/hr/attendance-machines')->assertForbidden();
    }
}
