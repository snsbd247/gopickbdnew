<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ModuleSettings;
use App\Filament\Pages\Roles;
use App\Filament\Pages\SettingsHub;
use App\Filament\Pages\SubscriptionSettings;
use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Subscription;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** v1.38.0: Developer (মডিউল + সাবস্ক্রিপশন, সবার কাছে লুকানো) আর মাসিক সাবস্ক্রিপশনের লক */
class DeveloperSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = User::ROLE_SUPER_ADMIN, array $flags = []): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_active' => true]);
        $u->assignRole($role);
        if ($flags) {
            $u->forceFill($flags)->save();
        }

        return $u;
    }

    private function expireOn(string $date, int $grace = 3): void
    {
        $s = app(SettingsRepository::class);
        $s->setMany([Subscription::K_PLAN => 'monthly', Subscription::K_EXPIRES => $date, Subscription::K_GRACE => (string) $grace]);
    }

    public function test_developer_command_and_only_developer_sees_modules_and_subscription(): void
    {
        $this->artisan('app:developer', ['email' => 'dev@example.com', '--create' => true])->assertSuccessful();
        $dev = User::where('email', 'dev@example.com')->first();
        $this->assertTrue($dev->isDeveloper() && $dev->isSuperAdmin());
        $this->assertSame('Developer', $dev->roleLabel());

        // Platform owner আর Super Admin: সব পারে, শুধু মডিউল আর মেয়াদ নয়
        foreach ([$this->user(flags: ['is_platform_owner' => true]), $this->user()] as $u) {
            $this->actingAs($u);
            $this->get(ModuleSettings::getUrl())->assertForbidden();
            $this->get(SubscriptionSettings::getUrl())->assertForbidden();
            $this->get(SettingsHub::getUrl())->assertOk()->assertDontSee('Turn modules on or off')->assertDontSee('Plan, expiry date');
            $this->get(UserResource::getUrl())->assertOk();
        }

        // কমান্ডে বানানো ইউজারের পাসওয়ার্ড আলাদা — AuthenticateSession আগের সেশনের হ্যাশ মেলায়, তাই নতুন সেশন
        $this->flushSession();
        $this->actingAs($dev);
        $this->get(SettingsHub::getUrl())->assertOk()->assertSee('Turn modules on or off')->assertSee('Plan, expiry date');
        $this->get(ModuleSettings::getUrl())->assertOk();
        $this->get(SubscriptionSettings::getUrl())->assertOk();

        $this->artisan('app:developer', ['email' => 'dev@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($dev->fresh()->isDeveloper());
    }

    public function test_nobody_but_a_developer_sees_or_edits_a_developer(): void
    {
        $dev = $this->user(flags: ['is_developer' => true]);
        $boss = $this->user(flags: ['is_platform_owner' => true]);
        $admin = $this->user();

        foreach ([$boss, $admin] as $u) {
            $this->actingAs($u);
            $this->assertFalse(UserResource::getEloquentQuery()->whereKey($dev->id)->exists());
            $this->get(UserResource::getUrl('edit', ['record' => $dev]))->assertNotFound();
            $this->get(UserResource::getUrl())->assertOk()->assertDontSee($dev->email);
        }
        $this->actingAs($admin);
        $superCount = collect(Livewire::test(Roles::class)->instance()->roles())->firstWhere('name', User::ROLE_SUPER_ADMIN)['users'];
        $this->assertSame(2, $superCount); // Developer গোনা হয় না

        $this->actingAs($dev);
        $this->assertTrue(UserResource::getEloquentQuery()->whereKey($dev->id)->exists());
    }

    public function test_lifetime_never_locks_and_monthly_locks_after_grace(): void
    {
        $this->assertFalse(Subscription::limited());
        $this->assertFalse(Subscription::locked());

        Carbon::setTestNow('2027-01-10 10:00');
        $this->expireOn('2027-01-15');
        $this->assertSame(5, Subscription::daysLeft());
        $this->assertStringContainsString('ends in 5 days', Subscription::warning());

        Carbon::setTestNow('2027-01-15 23:59');
        $this->assertFalse(Subscription::expired());
        Carbon::setTestNow('2027-01-16 00:00');
        $this->assertTrue(Subscription::expired());
        $this->assertFalse(Subscription::locked()); // গ্রেস: ১৬, ১৭, ১৮
        Carbon::setTestNow('2027-01-18 23:59');
        $this->assertFalse(Subscription::locked());
        Carbon::setTestNow('2027-01-19 00:00');
        $this->assertTrue(Subscription::locked());
    }

    public function test_expired_staff_go_to_payment_page_and_developer_keeps_working(): void
    {
        $dev = $this->user(flags: ['is_developer' => true]);
        $owner = $this->user(flags: ['is_platform_owner' => true]);
        $cashier = $this->user(User::ROLE_CASHIER);
        app(SettingsRepository::class)->setMany([Subscription::K_PAY_TO => 'bKash 01700000000', Subscription::K_AMOUNT => '৳ 1,500']);
        $this->expireOn(now()->subDays(10)->toDateString());

        foreach ([$owner, $cashier] as $u) {
            $this->actingAs($u)->get(Dashboard::getUrl())->assertRedirect(route('subscription.expired'));
            $this->get(route('subscription.expired'))->assertStatus(402)
                ->assertSee('Your subscription has expired')->assertDontSee('সাবস্ক্রিপশনের মেয়াদ শেষ হয়ে গেছে')
                ->assertSee('bKash 01700000000')->assertSee('৳ 1,500');
            $this->get(route('admin.invoices'))->assertRedirect(route('subscription.expired')); // প্রিন্টও বন্ধ
            // Livewire অনুরোধ → 402
            $this->withHeader('X-Livewire', 'true')->get(Dashboard::getUrl())->assertStatus(402);
            $this->flushHeaders();
        }

        $this->actingAs($dev)->get(Dashboard::getUrl())->assertOk()->assertSee('Only the developer can use the software');
        $this->get(route('subscription.expired'))->assertRedirect('/admin');

        // ওয়েবসাইট চলতে থাকে, লগইন পেজও খোলে
        auth()->logout();
        $this->get('/admin/login')->assertOk();

        // Developer মেয়াদ বাড়ালে সাথে সাথে খুলে যায়
        $this->actingAs($dev);
        Livewire::test(SubscriptionSettings::class)->callAction('m1');
        $this->assertFalse(Subscription::locked());
        $this->assertSame(now()->addMonthNoOverflow()->toDateString(), Subscription::expiresOn()->toDateString()); // শেষ হয়ে গেলে আজ থেকে
        $this->actingAs($cashier)->get(route('subscription.expired'))->assertRedirect('/admin');
        $this->assertSame('+1 month', Subscription::history()[0]['what']);

        Livewire::actingAs($dev)->test(SubscriptionSettings::class)->callAction('mminus1');
        $this->assertSame(now()->toDateString(), Subscription::expiresOn()->toDateString());
    }

    public function test_every_list_shows_50_with_100_200_500_options(): void
    {
        $this->actingAs($this->user());
        Livewire::test(\App\Filament\Resources\ProductResource\Pages\ListProducts::class)
            ->assertSet('tableRecordsPerPage', 50)
            ->assertSee(['100', '200', '500']);
        $this->assertSame([50, 100, 200, 500], Livewire::test(\App\Filament\Resources\CustomerResource\Pages\ListCustomers::class)
            ->instance()->getTable()->getPaginationPageOptions());
    }

    public function test_developer_saves_plan_and_payment_details(): void
    {
        $dev = $this->user(flags: ['is_developer' => true]);
        $this->actingAs($dev);
        Livewire::test(SubscriptionSettings::class)
            ->set('data.plan', 'yearly')->set('data.expires', '2030-06-30')->set('data.grace', 5)
            ->set('data.pay_to', 'Nagad 01800000000')->set('data.phone', '01900000000')
            ->call('save')->assertHasNoErrors();
        $this->assertSame(['yearly', '2030-06-30', 5], [Subscription::plan(), Subscription::expiresOn()->toDateString(), Subscription::graceDays()]);
        $this->assertSame('Nagad 01800000000', Subscription::payment()['pay_to']);

        Livewire::test(SubscriptionSettings::class)->set('data.plan', 'lifetime')->call('save');
        $this->assertFalse(Subscription::limited());
        $this->assertNull(Subscription::expiresOn());
    }
}
