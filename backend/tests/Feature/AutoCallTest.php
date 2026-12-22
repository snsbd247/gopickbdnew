<?php

namespace Tests\Feature;

use App\Jobs\PlaceAutoCall;
use App\Models\AutoCall;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\OrderCall;
use App\Models\Product;
use App\Models\User;
use App\Services\AutoCall\AutoCallService;
use App\Services\Order\OrderService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** অর্ডার কনফার্মেশনের অটো কল (plan.md §৯.ক) — টেস্ট মোড, কোনো আসল কল নয় */
class AutoCallTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;

    private SettingsRepository $s;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(); // কোথাও বাইরে যেন কিছু না যায়
        $this->seed(RolesSeeder::class);
        $this->s = app(SettingsRepository::class);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        Carbon::setTestNow(Carbon::parse('2026-12-19 11:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function turnOn(array $extra = []): void
    {
        $this->s->set(Modules::KEY, json_encode(['auto_call' => true]));
        $this->s->set('autocall.enabled', '1');
        $this->s->set('autocall.webhook_token', 'test-hook-token-123456', encrypted: true);
        foreach ($extra as $k => $v) {
            $this->s->set($k, $v);
        }
    }

    private function place(array $extra = [], string $source = Order::SOURCE_WEBSITE, array $meta = []): Order
    {
        return app(OrderService::class)->place([
            'name' => 'তানিয়া', 'phone' => '01911000301', 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $this->zone->id,
            'items' => [['product_id' => Product::factory()->create(['price' => 250, 'name' => ['en' => 'Fog Light Switch', 'bn' => 'ফগ লাইট সুইচ']])->id, 'qty' => 2]],
        ] + $extra, $source, $meta);
    }

    private function dueNow(): void
    {
        Carbon::setTestNow(now()->addMinutes(6));
        app(AutoCallService::class)->runDue();
    }

    public function test_off_by_default_and_module_needed(): void
    {
        $this->assertFalse(Modules::enabled('auto_call'));
        $this->place();
        $this->assertSame(0, AutoCall::count());

        $this->s->set('autocall.enabled', '1'); // দোকান চালু করলেও মডিউল ছাড়া নয়
        $this->place(['phone' => '01911000302']);
        $this->assertSame(0, AutoCall::count());
    }

    public function test_press_1_confirms_the_order(): void
    {
        $this->turnOn();
        $o = $this->place();
        $c = AutoCall::sole();
        $this->assertSame('2026-12-19 11:05', $c->scheduled_at->format('Y-m-d H:i'));

        $this->dueNow();
        $c->refresh();
        $this->assertSame(AutoCall::CALLING, $c->status);
        $this->assertSame('test-'.$c->id, $c->provider_ref); // কিউ sync — টেস্ট ড্রাইভার
        $this->assertNotNull($c->message);
        $this->assertStringContainsString('Fog Light Switch 2 pcs', $c->message);
        $this->assertStringContainsString('total '.\App\Services\Report\DashboardData::bdt((float) $o->total).' taka', $c->message);

        $this->postJson('/api/webhooks/auto-call', ['reference' => $c->provider_ref, 'status' => 'answered', 'digit' => '1'],
            ['X-Webhook-Token' => 'test-hook-token-123456'])->assertOk();

        $this->assertSame(Order::CONFIRMED, $o->fresh()->status);
        $this->assertSame('confirmed', $c->fresh()->outcome);
        $call = OrderCall::sole();
        $this->assertNull($call->staff_id);
        $this->assertSame('confirmed', $call->result);
        $this->assertSame('system', $o->histories()->first()->source);

        // একই ফল আবার এলে কিছু হয় না
        $this->postJson('/api/webhooks/auto-call', ['reference' => $c->provider_ref, 'digit' => '2'], ['X-Webhook-Token' => 'test-hook-token-123456'])->assertOk();
        $this->assertSame('confirmed', $c->fresh()->outcome);
        $this->assertSame(1, OrderCall::count());
    }

    public function test_epbx_places_the_call_and_reads_its_get_results(): void
    {
        $this->turnOn(['autocall.provider' => 'epbx']);
        $this->s->set('autocall.epbx.token', 'epbx-fake-token-abc', encrypted: true);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(['epbx.bd/*' => Http::sequence()
            ->push(['status' => 'success', 'call_id' => 'C77'], 200)
            ->push(['status' => 'error', 'message' => 'Insufficient balance'], 402)
            ->push(['status' => 'success', 'call_id' => 'C79'], 200)]);

        $o = $this->place();
        $this->dueNow();
        $c = AutoCall::sole();
        $this->assertSame('epbx', $c->provider);
        $this->assertSame('epbx-C77', $c->provider_ref);
        Http::assertSent(fn ($r) => $r->url() === \App\Services\AutoCall\EpbxVoiceCaller::DEFAULT_URL
            && $r->hasHeader('Authorization', 'Bearer epbx-fake-token-abc')
            && $r['phone_number'] === '01911000301' && $r['is_ivr'] === true
            && str_contains($r['custom_text'], 'Press 1')
            && str_contains($r['webhook_url'], '/api/webhooks/auto-call?ref='.$c->id.'&token=test-hook-token-123456'));

        // ePBX ফল পাঠায় GET দিয়ে: না ধরলে আবার কল
        $hook = fn (int $id, string $q) => $this->getJson('/api/webhooks/auto-call?ref='.$id.'&token=test-hook-token-123456&'.$q);
        $hook($c->id, 'phone=01911000301&status=NOANSWER&digit=')->assertOk();
        $this->assertSame('no_answer', $c->fresh()->outcome);
        $next = AutoCall::where('attempt', 2)->sole();

        // ePBX ভুল দিলে (ব্যালান্স নেই) → ব্যর্থ, পরে আবার
        Carbon::setTestNow(now()->addMinutes(31));
        app(AutoCallService::class)->runDue();
        $this->assertSame('failed', $next->fresh()->outcome);
        $this->assertStringContainsString('ePBX 402 Insufficient balance', (string) $next->fresh()->note);

        Carbon::setTestNow(now()->addMinutes(31));
        app(AutoCallService::class)->runDue();
        $third = AutoCall::where('attempt', 3)->sole();
        $this->assertSame('epbx-C79', $third->provider_ref);

        $this->getJson('/api/webhooks/auto-call?ref='.$third->id.'&token=wrong&status=confirmed&digit=1')->assertStatus(401);
        $this->getJson('/api/webhooks/auto-call?ref='.$third->id.'&status=confirmed&digit=1')->assertStatus(401);
        $this->assertSame(Order::PENDING, $o->fresh()->status);
        $hook($third->id, 'order_id=1&status=confirmed&digit=1&digit_pressed=1')->assertOk();
        $this->assertSame(Order::CONFIRMED, $o->fresh()->status);
        $this->assertSame('confirmed', $third->fresh()->outcome);
        Http::assertSentCount(3);
    }

    public function test_epbx_status_names_are_understood(): void
    {
        $p = fn (string $s, $d = null) => \App\Http\Controllers\Webhook\AutoCallWebhookController::parse($s, $d);
        $this->assertSame(['answered', '1'], $p('confirmed', '1'));
        $this->assertSame(['answered', '2'], $p('rejected'));
        $this->assertSame(['answered', '3'], $p('pressed_3', '3'));
        $this->assertSame(['no_answer', null], $p('No Response', ''));
        $this->assertSame(['no_answer', null], $p('NOANSWER'));
        $this->assertSame(['no_answer', null], $p('CANCELLED'));
        $this->assertSame(['busy', null], $p('BUSY'));
        $this->assertSame(['failed', null], $p('FAILED'));
        $this->assertSame(['answered', null], $p('completed'));
    }

    public function test_settings_show_epbx_fields(): void
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
        $this->turnOn();
        \Livewire\Livewire::test(\App\Filament\Pages\IntegrationSettings::class)
            ->assertSee('Auto confirmation call')->assertDontSee('ePBX API token')
            ->set('data.autocall__provider', 'epbx')->assertSee(['ePBX API token', 'ePBX caller ID (optional)']);
    }

    public function test_press_2_and_3_only_mark_for_staff(): void
    {
        $this->turnOn();
        $a = $this->place();
        $b = $this->place(['phone' => '01911000303']);
        $this->dueNow();
        $svc = app(AutoCallService::class);
        $svc->result(AutoCall::where('order_id', $a->id)->sole(), 'answered', '2');
        $svc->result(AutoCall::where('order_id', $b->id)->sole(), 'answered', '3');

        $this->assertSame(Order::PENDING, $a->fresh()->status); // বাতিল স্টাফ করেন
        $this->assertSame(Order::PENDING, $b->fresh()->status);
        $this->assertSame('cancelled', $a->calls()->first()->result);
        $this->assertSame('callback', $b->calls()->first()->result);
        $this->assertSame(['Wants to cancel', 'bad'], AutoCall::where('order_id', $a->id)->sole()->badge());
    }

    public function test_no_answer_retries_then_gives_up(): void
    {
        $this->turnOn(['autocall.retries' => '2', 'autocall.retry_gap' => '30']);
        $o = $this->place();
        $svc = app(AutoCallService::class);

        $this->dueNow();
        foreach ([1, 2, 3] as $attempt) {
            $c = AutoCall::where('order_id', $o->id)->where('attempt', $attempt)->sole();
            $this->assertSame(AutoCall::CALLING, $c->status, "attempt $attempt");
            $svc->result($c, 'no_answer');
            Carbon::setTestNow(now()->addMinutes(31));
            $svc->runDue();
        }
        $this->assertSame(3, AutoCall::where('order_id', $o->id)->count());
        $this->assertSame('no_answer', OrderCall::sole()->result);
        $this->assertStringContainsString('after 3 tries', OrderCall::sole()->note);
        $this->assertSame(Order::PENDING, $o->fresh()->status);
    }

    public function test_quiet_hours_daily_limit_and_skips(): void
    {
        $this->turnOn(['autocall.daily_limit' => '1']);
        Carbon::setTestNow(Carbon::parse('2026-12-19 22:30:00'));
        $night = $this->place();
        $this->assertSame('2026-12-20 09:00', AutoCall::where('order_id', $night->id)->sole()->scheduled_at->format('Y-m-d H:i'));

        // কল যাবে না: বিকাশ, স্টাফের বানানো, POS/ফোন সোর্স, Blocked কাস্টমার
        $this->place(['phone' => '01911000310', 'payment_method' => 'bkash']);
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->place(['phone' => '01911000311'], Order::SOURCE_PHONE, ['created_by' => $staff->id]);
        $this->assertSame(1, AutoCall::count());

        // দিনে ১টা: দ্বিতীয়টা পরের দিনে সরে
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00'));
        $day = $this->place(['phone' => '01911000312']);
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:10:00'));
        $svc = app(AutoCallService::class);
        $this->assertSame(1, $svc->runDue());
        $this->assertSame(AutoCall::CALLING, AutoCall::where('order_id', $night->id)->sole()->status);
        $this->assertSame('2026-12-21 09:00', AutoCall::where('order_id', $day->id)->sole()->scheduled_at->format('Y-m-d H:i'));

        // স্টাফ নিজে কনফার্ম করলে কল বাদ
        app(\App\Services\Order\OrderStatusService::class)->change($day->fresh(), Order::CONFIRMED);
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:01:00'));
        $svc->runDue();
        $this->assertSame(AutoCall::SKIPPED, AutoCall::where('order_id', $day->id)->sole()->status);
    }

    public function test_webhook_needs_the_secret_token(): void
    {
        $this->turnOn();
        $o = $this->place();
        $this->dueNow();
        $c = AutoCall::sole();

        $this->postJson('/api/webhooks/auto-call', ['reference' => $c->provider_ref, 'digit' => '1'])->assertStatus(401);
        $this->postJson('/api/webhooks/auto-call', ['reference' => $c->provider_ref, 'digit' => '1'], ['X-Webhook-Token' => 'wrong'])->assertStatus(401);
        $this->postJson('/api/webhooks/auto-call', ['reference' => 'nope', 'digit' => '1'], ['X-Webhook-Token' => 'test-hook-token-123456'])->assertStatus(404);
        $this->assertSame(Order::PENDING, $o->fresh()->status);

        $this->postJson('/api/webhooks/auto-call', ['reference' => $c->provider_ref, 'digit' => '1'], ['Authorization' => 'Bearer test-hook-token-123456'])->assertOk();
        $this->assertSame(Order::CONFIRMED, $o->fresh()->status);
    }

    public function test_job_is_queued_not_called_inline(): void
    {
        Bus::fake([PlaceAutoCall::class]);
        $this->turnOn();
        $this->place();
        $this->dueNow();
        Bus::assertDispatched(PlaceAutoCall::class, 1);
        $this->assertNull(AutoCall::sole()->provider_ref);
    }
}
