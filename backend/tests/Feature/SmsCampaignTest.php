<?php

namespace Tests\Feature;

use App\Filament\Resources\SmsCampaignResource\Pages\CreateSmsCampaign;
use App\Filament\Resources\SmsCampaignResource\Pages\ListSmsCampaigns;
use App\Filament\Resources\SmsCampaignResource\Pages\ViewSmsCampaign;
use App\Filament\Resources\SmsOptOutResource\Pages\ManageSmsOptOuts;
use App\Jobs\SendCampaignSms;
use App\Jobs\SendShopSms;
use App\Models\Customer;
use App\Models\Order;
use App\Models\SmsCampaign;
use App\Models\SmsCampaignPerson;
use App\Models\SmsOptOut;
use App\Models\User;
use App\Services\Campaigns\Campaigns;
use App\Services\Settings\SettingsRepository;
use App\Services\Sms\SmsManager;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** SMS ক্যাম্পেইন (মডিউল sms_campaigns, plan.md §১৪.ঠ-১১) */
class SmsCampaignTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private Campaigns $svc;

    /** @var array<int, string> */
    private array $went = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['sms_campaigns' => true, 'pos' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
        $this->svc = app(Campaigns::class);
        $this->travelTo(Carbon::parse('2027-01-10 12:00', 'Asia/Dhaka'));
    }

    private function sms(bool $ok = true): void
    {
        $this->mock(SmsManager::class, function ($m) use ($ok) {
            $m->shouldReceive('ready')->andReturn(true);
            $m->shouldReceive('deliver')->andReturnUsing(function ($phone, $text) use ($ok) {
                $this->went[$phone] = $text;

                return ['ok' => $ok, 'provider' => 'test', 'id' => null, 'error' => $ok ? null : 'No balance'];
            });
        });
    }

    private function customer(string $phone, array $d = [], ?int $daysAgo = null): Customer
    {
        $c = Customer::create($d + ['name' => 'C'.substr($phone, -2), 'phone' => $phone]);
        if ($daysAgo !== null) {
            $this->order($c, 500, now()->subDays($daysAgo));
        }

        return $c;
    }

    private function order(Customer $c, float $total, \DateTimeInterface $at): Order
    {
        static $n = 0;
        $o = Order::create(['order_no' => 'T-'.++$n, 'customer_id' => $c->id, 'source' => 'store', 'name' => $c->name, 'phone' => $c->phone, 'address' => 'Mirpur 10, Dhaka', 'subtotal' => $total, 'total' => $total, 'cod_amount' => 0, 'payment_method' => 'pos', 'status' => Order::DELIVERED]);
        $o->forceFill(['created_at' => $at])->save();

        return $o;
    }

    private function campaign(array $d = []): SmsCampaign
    {
        return SmsCampaign::create($d + ['name' => 'Eid', 'message' => 'Dear {name}, 10% off at {shop}. Stop: {stop}', 'filters' => []]);
    }

    private function work(SmsCampaign $c): void
    {
        foreach (SmsCampaignPerson::where('sms_campaign_id', $c->id)->where('status', 'queued')->pluck('id') as $id) {
            app()->call([new SendCampaignSms($id), 'handle']);
        }
    }

    public function test_audience(): void
    {
        $this->customer('01711111111', ['total_spent' => 9000], 5);
        $this->customer('01722222222', ['total_spent' => 500], 100);
        $this->customer('01733333333', ['address' => 'Mirpur 2']);
        $this->customer('01744444444', ['is_blocked' => true], 5);
        $this->customer('0255555', [], 5); // ভুল নম্বর
        $this->customer('01766666666', [], 5);
        SmsOptOut::create(['phone' => '01766666666']);
        $who = fn (array $f) => $this->svc->audience($f)->orderBy('phone')->pluck('phone')->map(fn ($p) => $p[3])->implode('');
        $this->assertSame('123', $who([]));
        $this->assertSame('1', $who(['bought_within' => 30]));
        $this->assertSame('2', $who(['not_bought_for' => 60]));
        $this->assertSame('1', $who(['min_spent' => 1000]));
        $this->assertSame('123', $who(['area' => 'mirpur']));
        $this->assertSame('', $who(['area' => '%zz']));
        $this->assertNotEmpty(Campaigns::describe(['bought_within' => 30, 'area' => 'Mirpur']));
    }

    public function test_send_only_by_day_and_stop_link(): void
    {
        $this->sms();
        $a = $this->customer('01711111111', ['name' => 'Karim'], 5);
        $this->customer('01722222222', ['name' => 'Salma'], 5);
        $c = $this->svc->start($this->campaign(), null, $this->mgr);
        $this->assertSame([SmsCampaign::SENDING, 2], [$c->status, $c->people]);

        // রাতে নয়
        $this->travelTo(Carbon::parse('2027-01-10 23:00', 'Asia/Dhaka'));
        $this->assertSame(0, $this->svc->tick());
        $this->travelTo(Carbon::parse('2027-01-11 09:05', 'Asia/Dhaka'));
        Queue::fake();
        $this->assertSame(2, $this->svc->tick());
        $this->assertSame(0, $this->svc->tick()); // একই জনকে দুবার নয়
        Queue::assertPushedOn('low', SendCampaignSms::class);

        // লিংকে গিয়ে বন্ধ: GET নিজে বন্ধ করে না
        $code = SmsCampaignPerson::where('phone', '01722222222')->value('code');
        $this->get('/stop/'.$code)->assertOk()->assertSee('Stop offer SMS')->assertDontSee('01722222222');
        $this->assertSame(0, SmsOptOut::count());
        $this->post('/stop/'.$code)->assertRedirect('/stop/'.$code);
        $this->get('/stop/'.$code)->assertSee('You will not get offer SMS');
        $this->get('/stop/AAAAAAAA')->assertNotFound();

        $this->work($c);
        $this->assertSame(['01711111111'], array_keys($this->went));
        $this->assertStringContainsString('Dear Karim', $this->went['01711111111']);
        $this->assertStringContainsString('/stop/', $this->went['01711111111']);
        $this->svc->tick();
        $this->assertSame(SmsCampaign::DONE, $c->fresh()->status);
        $this->assertSame(['sent' => 1, 'failed' => 0, 'skipped' => 1, 'left' => 0], $this->svc->counts($c));

        // এর পরের কেনা
        $this->order($a, 700, now()->addDays(2));
        $this->order($a, 999, now()->addDays(20));
        $this->assertEquals(['people' => 1, 'orders' => 1, 'amount' => 700], $this->svc->result($c));
    }

    public function test_stops_when_sms_do_not_go(): void
    {
        $this->sms(false);
        foreach (range(10, 24) as $i) {
            $this->customer('017000000'.$i);
        }
        $c = $this->svc->start($this->campaign(['message' => 'Offer']), null, $this->mgr);
        Queue::fake();
        $this->svc->tick();
        $this->work($c);
        $this->assertSame(SmsCampaign::STOPPED, $c->fresh()->status);
        $this->assertSame(10, $this->svc->counts($c)['failed']);
        $this->assertCount(10, $this->went);

        $this->expectException(RuntimeException::class);
        $this->svc->start($c->fresh(), null, $this->mgr); // আবার চালু হয় না
    }

    public function test_pages(): void
    {
        $this->sms();
        Queue::fake();
        $this->customer('01711111111', ['name' => 'Karim'], 5);
        Livewire::test(ListSmsCampaigns::class)->callAction('setup', ['price' => 0.5, 'from' => 10, 'to' => 18])->assertHasNoActionErrors();
        $this->assertSame([10, 18], $this->svc->hours());
        app(SettingsRepository::class)->set(Campaigns::TO, '23');
        $this->assertSame([10, 21], $this->svc->hours()); // রাত ৯টার পরে কখনো নয়

        Livewire::test(CreateSmsCampaign::class)->fillForm(['name' => 'Winter', 'message' => 'Sale at {shop}', 'filters' => ['bought_within' => 30]])->assertSee('How many')->call('create')->assertHasNoFormErrors();
        $c = SmsCampaign::firstOrFail();
        $this->assertEquals(['bought_within' => 30], $c->filters);
        Livewire::test(ViewSmsCampaign::class, ['record' => $c->id])->assertSee('Bought in the last 30 days')
            ->callAction('test', ['phone' => '01799999999'])->callAction('send', ['when' => 'later', 'at' => now()->addDay()->format('Y-m-d H:i:s')])->assertHasNoActionErrors();
        Queue::assertPushed(SendShopSms::class, 1);
        $this->assertSame('Scheduled', $c->fresh()->state()[0]);
        $this->assertSame(0, $this->svc->tick());
        $this->get('/admin/sms-campaigns/'.$c->id.'/edit')->assertForbidden();
        Livewire::test(ViewSmsCampaign::class, ['record' => $c->id])->callAction('stopIt')->callAction('copy');
        $this->assertSame([SmsCampaign::STOPPED, 2], [$c->fresh()->status, SmsCampaign::count()]);
        Livewire::test(ManageSmsOptOuts::class)->callAction('create', ['phone' => '+8801711111111'])->assertHasNoActionErrors()->assertSee('Karim');
        $this->assertSame(0, $this->svc->audience([])->count());

        $cashier = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $cashier->assignRole(User::ROLE_CASHIER);
        $this->actingAs($cashier, 'web');
        $this->get('/admin/sms-campaigns')->assertForbidden();
    }
}
