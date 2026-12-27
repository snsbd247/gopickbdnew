<?php

namespace Tests\Feature;

use App\Filament\Pages\Account\TwoStepLogin;
use App\Filament\Pages\Roles;
use App\Filament\Resources\ActivityLogResource;
use App\Filament\Resources\ActivityLogResource\Pages\ListActivityLogs;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\TwoFactorSecret;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Security\Totp;
use App\Services\Security\TwoFactor;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** দুই ধাপের লগইন আর কাজের হিসাব (plan.md §১৪.ঠ-১) */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->owner = $this->user(User::ROLE_SUPER_ADMIN);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN, 'password' => 'Secret123']);
        $u->assignRole($role);

        return $u;
    }

    private function codeFor(User $u, int $ahead = 0): string
    {
        return Totp::at(TwoFactorSecret::where('user_id', $u->id)->first()->secret, intdiv(now()->getTimestamp(), 30) + $ahead);
    }

    public function test_totp_matches_the_rfc_example(): void
    {
        // RFC 6238, "12345678901234567890"
        $this->assertSame('287082', Totp::at('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv(59, 30)));
        $this->assertSame('081804', Totp::at('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv(1111111109, 30)));
        $this->assertSame(32, strlen(Totp::secret()));
    }

    public function test_turning_on_then_every_page_needs_the_code(): void
    {
        $this->actingAs($this->owner, 'web');
        $this->get('/admin')->assertOk(); // বন্ধ থাকলে আগের মতো

        $t = Livewire::test(TwoStepLogin::class)->set('password', 'wrong')->call('start')->assertHasErrors('password')
            ->set('password', 'Secret123')->call('start')->assertHasNoErrors()->assertSee('Scan with your authenticator app')->assertSeeHtml('<svg');
        $t->set('code', '000000')->call('confirm')->assertHasErrors('code');
        $t->set('code', $this->codeFor($this->owner))->call('confirm')->assertHasNoErrors()->assertSee('Save your recovery codes');
        $codes = $t->get('codes');
        $this->assertCount(8, $codes);
        $this->get('/admin')->assertOk(); // এই ব্রাউজার পাস করা

        // নতুন সেশন: পাসওয়ার্ড দিয়ে ঢুকলেও কোড ছাড়া কিছু খোলে না
        session()->flush();
        $this->actingAs($this->owner->fresh(), 'web');
        $this->get('/admin/stock')->assertRedirect(route('two-factor.challenge'));
        $this->get('/admin/invoices?ids=1')->assertRedirect(route('two-factor.challenge'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Enter your login code');
        $this->from('/admin/two-step')->post('/admin/two-step', ['code' => '123123'])->assertSessionHasErrors('code');
        $this->from('/admin/two-step')->post('/admin/two-step', ['code' => $this->codeFor($this->owner)])->assertSessionHasErrors('code'); // ব্যবহার করা কোড আবার নয়
        $this->travel(31)->seconds();
        $this->post('/admin/two-step', ['code' => $this->codeFor($this->owner)])->assertRedirect(url('/admin/invoices?ids=1'));
        $this->get('/admin')->assertOk();

        // উদ্ধারের কোড একবারই চলে
        session()->flush();
        $this->actingAs($this->owner->fresh(), 'web');
        $this->post('/admin/two-step', ['code' => strtoupper($codes[0])])->assertRedirect(url('/admin'));
        $this->assertFalse(app(TwoFactor::class)->check($this->owner, $codes[0]));
        $raw = \DB::table('two_factor_secrets')->value('secret');
        $this->assertStringNotContainsString(TwoFactorSecret::first()->secret, $raw); // DB-তে encrypted
    }

    public function test_too_many_wrong_codes_are_blocked(): void
    {
        $tfa = app(TwoFactor::class);
        $tfa->begin($this->owner);
        $tfa->confirm($this->owner, $this->codeFor($this->owner));
        session()->flush();
        $this->actingAs($this->owner->fresh(), 'web');
        foreach (range(1, 5) as $i) {
            $this->from('/admin/two-step')->post('/admin/two-step', ['code' => '11111'.$i]);
        }
        $this->travel(31)->seconds();
        $this->from('/admin/two-step')->post('/admin/two-step', ['code' => $this->codeFor($this->owner)])->assertSessionHasErrors('code');
        $this->get('/admin')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_role_can_require_it_and_super_admin_can_reset_it(): void
    {
        $this->actingAs($this->owner, 'web');
        Livewire::test(Roles::class)->set('role', User::ROLE_MANAGER)->call('toggleTwoStep')->assertSee('required for this role');
        $mgr = $this->user(User::ROLE_MANAGER);
        $this->actingAs($mgr, 'web');
        $this->get('/admin')->assertRedirect(TwoStepLogin::getUrl());
        $this->get(TwoStepLogin::getUrl())->assertOk()->assertSee('Your role must use 2-step login');
        $tfa = app(TwoFactor::class);
        $tfa->begin($mgr);
        $tfa->confirm($mgr, $this->codeFor($mgr));
        $this->get('/admin')->assertOk();
        Livewire::test(TwoStepLogin::class)->set('password', 'Secret123')->call('disable')->assertForbidden();

        $this->actingAs($this->owner, 'web');
        Livewire::test(ListUsers::class)->callTableAction('resetTwoStep', $mgr);
        $this->assertFalse(TwoFactorSecret::where('user_id', $mgr->id)->exists());
        $this->assertTrue(ActivityLog::where('action', 'security')->where('subject', 'like', '%reset by%')->exists());
    }

    public function test_changes_are_logged_without_secrets(): void
    {
        Modules::save(['inventory' => true]);
        $mgr = $this->user(User::ROLE_MANAGER);
        $p = Product::factory()->create(['name' => 'Tea', 'price' => 200, 'stock' => 5]);
        $this->assertSame(0, ActivityLog::where('subject', 'Tea')->count()); // স্টাফ ছাড়া কাজ লেখা হয় না

        $this->actingAs($mgr, 'web');
        $p->update(['price' => 180]);
        $log = ActivityLog::where('area', 'Products')->sole();
        $this->assertSame(['price' => ['200', '180']], $log->changes);
        $this->assertSame([$mgr->id, 'updated', 'Tea'], [$log->user_id, $log->action, $log->subject]);

        app(StockService::class)->adjust($p->id, null, app(StockService::class)->defaultWarehouse()->id, -2, 'lost');
        $this->assertSame('-2', ActivityLog::where('area', 'Stock')->sole()->changes['qty'][1]);
        $p->delete();
        $this->assertSame('deleted', ActivityLog::where('area', 'Products')->latest('id')->value('action'));

        $s = app(SettingsRepository::class);
        $s->set('general.phone', '01711000000');
        $s->set('sms.greenweb.token', 'super-secret-token', true);
        $s->set('sms.greenweb.token', 'super-secret-token-2', true);
        $mgr->update(['password' => 'NewSecret99']);
        $all = json_encode(ActivityLog::all()->toArray());
        $this->assertStringContainsString('01711000000', $all);
        foreach (['super-secret', 'NewSecret', $mgr->fresh()->password] as $x) {
            $this->assertStringNotContainsString($x, $all);
        }
        $this->assertStringContainsString('changed (hidden)', $all);

        // দেখতে পারে Super Admin (আর যাকে টিক দেয়া হয়)
        $this->get(ActivityLogResource::getUrl())->assertForbidden();
        $this->actingAs($this->owner, 'web');
        Livewire::test(ListActivityLogs::class)->assertOk()->assertSee('Tea')->set('card', 'price')->assertCountTableRecords(1);
        $this->travel(400)->days();
        ActivityLog::where('created_at', '<', now()->subDays(365))->delete();
        $this->assertSame(0, ActivityLog::where('subject', 'Tea')->count());
    }
}
