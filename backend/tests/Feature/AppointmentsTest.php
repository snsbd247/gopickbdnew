<?php

namespace Tests\Feature;

use App\Filament\Pages\Appointments\AppointmentSettings;
use App\Filament\Resources\AppointmentResource\Pages\ManageAppointments;
use App\Filament\Resources\AppointmentServiceResource\Pages\ManageAppointmentServices;
use App\Filament\Resources\GarageJobResource\Pages\CreateGarageJob;
use App\Jobs\SendShopSms;
use App\Models\Appointment;
use App\Models\AppointmentService;
use App\Models\RepairJob;
use App\Models\User;
use App\Services\Appointments\Appointments;
use App\Services\Settings\SettingsRepository;
use App\Services\Sms\SmsSender;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** অ্যাপয়েন্টমেন্ট বুকিং (মডিউল appointments, plan.md §১৪.ঠ ৯) */
class AppointmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;
    private Appointments $ap;
    private CarbonImmutable $mon;
    private string $sms = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00')); // রবিবার
        $this->mon = CarbonImmutable::parse('2027-01-11');
        $this->seed(RolesSeeder::class);
        Modules::save(['appointments' => true, 'repairs' => true, 'garage' => true, 'pos' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->ap = app(Appointments::class);
        Queue::fake();
        $this->app->instance(SmsSender::class, new class($this->sms) implements SmsSender
        {
            public function __construct(private string &$last) {}

            public function send(string $phone, string $message): bool
            {
                $this->last = $message;

                return true;
            }
        });
    }

    private function service(array $d = [], array $staff = []): AppointmentService
    {
        $s = AppointmentService::create($d + ['name' => 'Full wash', 'minutes' => 60, 'price' => 500, 'is_online' => true, 'is_active' => true]);
        $s->staff()->sync($staff);

        return $s;
    }

    private function book(AppointmentService $s, string $time = '10:00', array $d = [], ?User $by = null): Appointment
    {
        return $this->ap->save(null, $d + ['service_id' => $s->id, 'date' => $this->mon->toDateString(), 'time' => $time, 'name' => 'Rahim', 'phone' => '01811000333'], $by);
    }

    public function test_customer_books_online_with_a_code_and_cancels(): void
    {
        $s = $this->service();
        $day = $this->mon->toDateString();
        $this->get('/book')->assertOk()->assertSee('Full wash')->assertSee('Mon');
        $this->get("/book?s={$s->id}&d={$day}")->assertOk()->assertSee('10:00 AM')->assertSee('Mobile number');
        $data = ['service_id' => $s->id, 'date' => $day, 'time' => '10:00', 'name' => 'Rahim', 'phone' => '01811000333', 'plate' => 'Dhaka Metro Ga 12-3456'];
        $this->post('/book', ['time' => '07:00'] + $data)->assertSessionHasErrors('time');
        $this->post('/book', ['phone' => '123'] + $data)->assertSessionHasErrors('phone');
        $this->post('/book', $data)->assertRedirect('/book/verify');
        $this->assertSame(0, Appointment::count());
        $this->get('/book/verify')->assertOk()->assertSee('018****333');
        $this->post('/book/verify', ['code' => '000000'])->assertSessionHasErrors('code');
        preg_match('/\d{6}/', $this->sms, $m);
        $a = null;
        $this->post('/book/verify', ['code' => $m[0]])->assertRedirectContains('/a/');
        $a = Appointment::sole();
        $this->assertSame(['confirmed', 'online', '2027-01-11 10:00'], [$a->status, $a->source, $a->starts_at->format('Y-m-d H:i')]);
        Queue::assertPushed(SendShopSms::class, fn ($j) => str_contains($j->message, 'Full wash is booked for') && str_contains($j->message, '/a/'.$a->token));
        $this->get('/a/'.$a->token)->assertOk()->assertSee('Your booking is confirmed')->assertDontSee('01811000333');
        // একই সময় আর খালি নেই
        $this->post('/book', $data)->assertSessionHasErrors('time');
        $this->post('/a/'.$a->token)->assertRedirect('/a/'.$a->token);
        $this->assertSame('cancelled', $a->fresh()->status);
        $this->assertArrayHasKey('10:00', $this->ap->slots($s, $this->mon));
        app(SettingsRepository::class)->set(Appointments::ONLINE, '0');
        $this->get('/book')->assertNotFound();
        $this->get('/a/'.$a->token)->assertOk();
    }

    public function test_free_times_follow_hours_break_closed_days_and_staff(): void
    {
        $s = $this->service();
        $set = app(SettingsRepository::class);
        $set->set(Appointments::HOURS, json_encode([1 => ['open' => '10:00', 'close' => '14:00', 'from' => '12:00', 'to' => '12:30']]));
        $this->assertSame(['10:00', '10:30', '11:00', '12:30', '13:00'], array_keys($this->ap->slots($s, $this->mon)));
        $this->assertSame([], $this->ap->slots($s, $this->mon->addDay())); // মঙ্গলবার বন্ধ

        [$a, $b] = [User::factory()->create(['type' => User::TYPE_ADMIN]), User::factory()->create(['type' => User::TYPE_ADMIN])];
        $w = $this->service(['name' => 'Paint'], [$a->id, $b->id]);
        $first = $this->book($w);
        $second = $this->book($w, '10:30');
        $this->assertNotSame($first->staff_id, $second->staff_id); // দুজন, এক সময়ে একজনের একটা
        $this->assertArrayNotHasKey('10:30', $this->ap->slots($w, $this->mon));
        $this->assertSame([$first->staff_id], $this->ap->slots($w, $this->mon)['11:00']);
        $set->set(Appointments::CLOSED, json_encode([['from' => '2027-01-11', 'to' => null, 'user_id' => $first->staff_id, 'note' => null]]));
        $this->assertArrayNotHasKey('11:00', $this->ap->slots($w, $this->mon));
        $this->assertArrayHasKey('13:00', $this->ap->slots($w, $this->mon));
        $set->set(Appointments::CLOSED, json_encode([['from' => '2027-01-10', 'to' => '2027-01-12', 'user_id' => null, 'note' => 'Eid']]));
        $this->assertSame([], $this->ap->slots($s, $this->mon));
    }

    public function test_same_time_limit_notice_and_phone_limit(): void
    {
        $s = $this->service();
        $this->book($s);
        try {
            $this->book($s, '10:30', ['phone' => '01811000444']);
            $this->fail('একই সময়ে একটাই');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not free', $e->getMessage());
        }
        app(SettingsRepository::class)->set(Appointments::PLACES, 2);
        $this->book($s, '10:30', ['phone' => '01811000444']);
        $this->assertArrayNotHasKey('10:00', $this->ap->slots($s, CarbonImmutable::today(), null, true)); // ২ ঘণ্টার কম
        $this->assertArrayHasKey('11:00', $this->ap->slots($s, CarbonImmutable::today(), null, true));
        $this->book($s, '13:00');
        $this->book($s, '15:00');
        $this->expectExceptionMessage('already have');
        $this->book($s, '17:00');
    }

    public function test_staff_screen_job_card_and_reminder(): void
    {
        $this->actingAs($this->mgr, 'web');
        $s = $this->service();
        Livewire::test(ManageAppointmentServices::class)->assertOk()->assertSee('Full wash');
        $p = Livewire::test(ManageAppointments::class)->assertOk();
        $p->callAction('create', ['phone' => '01811000333', 'name' => 'Rahim', 'service_id' => $s->id, 'date' => $this->mon->toDateString(), 'time' => '10:00', 'plate' => 'Dhaka Metro Ga 12-3456', 'sms' => true])->assertHasNoActionErrors();
        $a = Appointment::sole();
        Queue::assertPushed(SendShopSms::class, 1);
        $p->set('card', 'tomorrow')->callTableAction('edit', $a, ['time' => '11:00'])->assertHasNoTableActionErrors();
        $this->assertSame('11:00', $a->fresh()->starts_at->format('H:i'));

        $this->assertSame(0, $this->ap->remind()); // ডিফল্ট বন্ধ
        app(SettingsRepository::class)->set(Appointments::REMIND, 24);
        $this->travel(5)->hours();
        $this->assertSame(1, $this->ap->remind());
        $this->assertSame(0, $this->ap->remind());

        // এক চাপে জব কার্ড
        Livewire::withQueryParams(['plate' => $a->plate, 'phone' => $a->phone, 'name' => 'Rahim', 'problem' => 'Full wash', 'appointment' => $a->id])->test(CreateGarageJob::class)
            ->assertFormSet(['plate' => 'Dhaka Metro Ga 12-3456', 'phone' => '01811000333'])->call('create')->assertHasNoFormErrors();
        $this->assertSame(['arrived', RepairJob::sole()->id], [$a->fresh()->status, $a->fresh()->repair_job_id]);
        $p->callTableAction('done', $a->fresh());
        $this->assertSame('done', $a->fresh()->status);

        Livewire::test(AppointmentSettings::class)->assertOk()->set('data.hours.5.on', true)->set('data.hours.5.open', '15:00')->set('data.hours.5.close', '14:00')->call('save');
        $this->assertNull($this->ap->hours()[5]);
        Livewire::test(AppointmentSettings::class)->set('data.hours.5.on', true)->set('data.hours.5.open', '15:00')->set('data.hours.5.close', '20:00')->call('save')->assertHasNoErrors();
        $this->assertSame('15:00', $this->ap->hours()[5]['open']);

        Modules::save(['appointments' => false]);
        $this->get('/book')->assertNotFound();
        $this->get('/admin/appointments/bookings')->assertForbidden();
    }
}
