<?php

namespace Tests\Feature;

use App\Filament\Pages\IntegrationSettings;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\AndroidApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Android অ্যাপ (TWA, v1.41.0): /.well-known/assetlinks.json সেটিং থেকে */
class AndroidAppLinksTest extends TestCase
{
    use RefreshDatabase;

    private const FP = 'FF:E4:E2:13:33:2D:2C:39:B6:4B:08:87:C4:0F:91:51:1C:DE:CE:81:31:BE:39:60:E8:8B:47:19:BE:58:7D:EC';

    public function test_asset_links_are_404_until_set(): void
    {
        $this->get('/.well-known/assetlinks.json')->assertNotFound();

        app(SettingsRepository::class)->set(AndroidApp::CUSTOMER_PACKAGE, 'com.shop.app');
        $this->get('/.well-known/assetlinks.json')->assertNotFound(); // ফিঙ্গারপ্রিন্ট ছাড়া নয়
    }

    public function test_asset_links_list_both_apps_with_fingerprints(): void
    {
        $s = app(SettingsRepository::class);
        $s->set(AndroidApp::CUSTOMER_PACKAGE, 'com.shop.app');
        $s->set(AndroidApp::STAFF_PACKAGE, 'com.shop.staff');
        $s->set(AndroidApp::FINGERPRINTS, self::FP."\nnot-a-fingerprint");

        $json = $this->get('/.well-known/assetlinks.json')->assertOk()->json();

        $this->assertCount(2, $json);
        $this->assertSame(['delegate_permission/common.handle_all_urls'], $json[0]['relation']);
        $this->assertSame('com.shop.app', $json[0]['target']['package_name']);
        $this->assertSame('com.shop.staff', $json[1]['target']['package_name']);
        $this->assertSame([self::FP], $json[1]['target']['sha256_cert_fingerprints']);
    }

    public function test_fingerprint_is_normalized(): void
    {
        $raw = 'SHA256: '.strtolower(str_replace(':', '', self::FP));
        $this->assertSame(self::FP, AndroidApp::normalizeFingerprint($raw));
        $this->assertNull(AndroidApp::normalizeFingerprint('AB:CD'));
        $this->assertTrue(AndroidApp::validPackage('click.shop.app'));
        $this->assertFalse(AndroidApp::validPackage('shop'));
        $this->assertFalse(AndroidApp::validPackage('1shop.app'));
    }

    public function test_owner_saves_android_settings(): void
    {
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $owner = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_active' => true]);
        $owner->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($owner);

        Livewire::test(IntegrationSettings::class)
            ->set('data.android__staff_package', 'bad')
            ->call('save')
            ->assertHasErrors(['data.android__staff_package']);

        Livewire::test(IntegrationSettings::class)
            ->set('data.android__customer_package', 'com.shop.app')
            ->set('data.android__fingerprints', strtolower(self::FP))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(self::FP, app(SettingsRepository::class)->get(AndroidApp::FINGERPRINTS));
        $this->get('/.well-known/assetlinks.json')->assertOk()->assertJsonPath('0.target.package_name', 'com.shop.app');
    }
}
