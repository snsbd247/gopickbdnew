<?php

namespace Tests\Feature;

use App\Filament\Pages\ModuleSettings;
use App\Filament\Pages\SettingsHub;
use App\Filament\Resources\PurchaseResource;
use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use Database\Seeders\Clients\NokshiRongProfile;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** ফেজ ৯ — White-label, মডিউল, Platform owner, ইনস্টলার */
class WhiteLabelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function admin(bool $owner = false): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        if ($owner) {
            $u->forceFill(['is_platform_owner' => true])->save();
        }

        return $u;
    }

    public function test_missing_image_shows_main_logo_not_a_fixed_file(): void
    {
        $s = app(SettingsRepository::class);
        $this->assertStringEndsWith('/images/placeholder.svg', Brand::placeholder());

        $s->set(Brand::LOGO_ROUND, 'branding/round.png');
        $this->assertStringEndsWith('/storage/branding/round.png', Brand::placeholder());

        $s->set(Brand::LOGO, 'branding/wide.png');
        $this->assertStringEndsWith('/storage/branding/wide.png', Brand::placeholder());

        $html = (string) \App\Filament\Support\Ui::thumb(null, 'Rahim');
        $this->assertStringContainsString('/storage/branding/wide.png', $html);
        $this->assertStringContainsString('data-ph', $html);
        $this->assertStringNotContainsString('logo-round.png', $html);
    }

    public function test_brand_comes_from_settings_everywhere(): void
    {
        $s = app(SettingsRepository::class);
        $s->set('general.site_name', 'Rupkotha Fashion');
        $s->set(Brand::LOGO, 'branding/logo.png');
        $s->set(Brand::LOGO_ROUND, '/images/round.png');

        $this->assertSame('Rupkotha Fashion', Brand::name());
        $this->assertStringEndsWith('/storage/branding/logo.png', Brand::logo());
        $this->assertStringEndsWith('/images/round.png', Brand::logoRound());

        $api = $this->getJson('/api/bootstrap')->assertOk();
        $this->assertSame('Rupkotha Fashion', $api->json('brand.name'));
        $this->assertStringEndsWith('/storage/branding/logo.png', $api->json('brand.logo'));

        if (is_file(public_path('app/index.html'))) {
            $html = $this->get('/')->getContent();
            $this->assertStringContainsString('<title>Rupkotha Fashion', $html);
            $this->assertStringNotContainsString('NokshiRong', $html);
            $this->assertStringContainsString('<link rel="icon" href="', $html);
        }
    }

    public function test_code_has_no_hardcoded_shop_name(): void
    {
        $hits = [];
        $dirs = array_map('base_path', ['app', 'resources/views', 'lang', 'routes', 'config']);
        if (is_dir(base_path('../frontend/src'))) {
            $dirs[] = base_path('../frontend/src'); // স্টোরফ্রন্টও (দোকানের নিজস্ব শব্দসহ)
        }
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && preg_match('/NokshiRong|নকশীরঙ|nakshi kantha|নকশি কাঁথা/iu', (string) file_get_contents($f->getPathname()))) {
                    $hits[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $f->getPathname());
                }
            }
        }
        $this->assertSame([], $hits, 'Shop name must come from settings (Brand::name()).');
    }

    public function test_module_switch_hides_pages_and_api(): void
    {
        $this->actingAs($this->admin());
        $this->assertTrue(Modules::enabled('purchases'));
        $this->get(PurchaseResource::getUrl())->assertOk();

        Modules::save(['purchases' => false, 'landing_pages' => false, 'visitors' => false]);
        $this->assertFalse(PurchaseResource::canAccess());
        $this->get(PurchaseResource::getUrl())->assertForbidden();
        $this->getJson('/api/landing/anything')->assertNotFound();

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120'])
            ->postJson('/api/visit', ['vid' => 'aaaaaaaa-1', 'sid' => 'bbbbbbbb-1', 'path' => '/'])->assertOk();
        $this->assertSame(0, \App\Models\PageView::count());

        // অচেনা মডিউল চালু করা যায় না; Multi-vendor ডিফল্ট বন্ধ (ফেজ ১৫)
        Modules::save(['not_a_module' => true]);
        $this->assertFalse(Modules::enabled('not_a_module'));
        $this->assertFalse(Modules::enabled('multivendor'));
    }

    public function test_only_developer_controls_modules_and_is_hidden_from_staff(): void
    {
        $owner = $this->admin(owner: true);
        $owner->forceFill(['is_developer' => true])->save(); // v1.38.0: মডিউল শুধু Developer
        $client = $this->admin();

        $this->actingAs($client);
        $this->get(ModuleSettings::getUrl())->assertForbidden();
        $this->get(SettingsHub::getUrl())->assertOk()->assertDontSee('Turn modules on or off');
        $this->assertFalse(UserResource::getEloquentQuery()->whereKey($owner->id)->exists());

        $this->actingAs($owner);
        $this->get(SettingsHub::getUrl())->assertOk()->assertSee('Turn modules on or off');
        Livewire::test(ModuleSettings::class)->set('data.expenses', false)->call('save')->assertHasNoErrors();
        $this->assertFalse(Modules::enabled('expenses'));
        $this->assertTrue(UserResource::getEloquentQuery()->whereKey($owner->id)->exists());
    }

    public function test_platform_owner_command(): void
    {
        $this->artisan('app:platform-owner', ['email' => 'owner@example.com'])->assertFailed();
        $this->artisan('app:platform-owner', ['email' => 'owner@example.com', '--create' => true])->assertSuccessful();
        $u = User::where('email', 'owner@example.com')->first();
        $this->assertTrue($u->isPlatformOwner());
        $this->assertTrue($u->isSuperAdmin());

        $this->artisan('app:platform-owner', ['email' => 'owner@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($u->fresh()->isPlatformOwner());
    }

    public function test_installer_sets_up_a_new_client(): void
    {
        $this->artisan('app:install', [
            '--shop' => 'Rupkotha Fashion', '--phone' => '01700000000', '--locale' => 'bn',
            '--admin-email' => 'client@example.com', '--admin-password' => 'secret123', '--admin-name' => 'Client',
            '--owner-email' => 'owner@example.com', '--modules' => 'purchases,visitors', '--no-interaction' => true,
        ])->assertSuccessful();

        $s = app(SettingsRepository::class);
        $s->flush();
        $this->assertSame('Rupkotha Fashion', $s->get('general.site_name'));
        $this->assertSame('en', $s->get('general.default_locale')); // English only (v1.39.0)
        $this->assertNotNull($s->get('platform.installed_at'));
        $this->assertTrue(User::where('email', 'client@example.com')->first()->isSuperAdmin());
        $this->assertTrue(User::where('email', 'owner@example.com')->first()->isPlatformOwner());
        $this->assertTrue(User::where('email', 'owner@example.com')->first()->isDeveloper()); // developer-email না দিলে owner-ই
        $this->assertSame([true, false, true], [Modules::enabled('purchases'), Modules::enabled('expenses'), Modules::enabled('visitors')]);

        // দ্বিতীয়বার চালালে থামে
        $this->artisan('app:install', ['--no-interaction' => true])->assertFailed();
    }

    public function test_client_profile_and_update_command(): void
    {
        $this->seed(NokshiRongProfile::class);
        $this->assertSame('NokshiRong', Brand::name());
        $this->assertStringEndsWith('/images/logo-wordmark.png', Brand::logo());

        $this->artisan('app:update', ['--no-maintenance' => true])->assertSuccessful();
        $this->assertSame(trim((string) file_get_contents(base_path('VERSION'))), config('app.version'));
    }
}
