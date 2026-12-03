<?php

namespace Tests\Feature;

use App\Filament\Pages\Account\ChangePassword;
use App\Filament\Pages\Account\MyProfile;
use App\Filament\Pages\Dashboard;
use App\Models\User;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** প্রোফাইল মেনু, My profile আর Change password (মালিকের অনুরোধ 2026-12-03) */
class AccountProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function staff(string $role = User::ROLE_SUPER_ADMIN, array $attrs = []): User
    {
        $u = User::factory()->create(array_merge(['type' => User::TYPE_ADMIN, 'password' => 'oldpass123', 'name' => 'Rahim Uddin', 'email' => 'rahim@example.com'], $attrs));
        $u->assignRole($role);

        return $u;
    }

    public function test_user_menu_shows_card_and_links(): void
    {
        $this->actingAs($this->staff());
        $this->get(Dashboard::getUrl())->assertOk()
            ->assertSee('nr-um-head', false)->assertSee('rahim@example.com')->assertSee('Super Admin')
            ->assertSee('My profile')->assertSee('Change password')->assertSee('Visit website')->assertSee('Sign out')
            ->assertSee(MyProfile::getUrl())->assertSee(ChangePassword::getUrl());
    }

    public function test_profile_saves_photo_and_needs_password_to_change_email(): void
    {
        Storage::fake('public');
        $u = $this->staff();
        $this->staff(User::ROLE_MANAGER, ['email' => 'taken@example.com', 'phone' => '01700000099']);
        $this->actingAs($u);

        Livewire::test(MyProfile::class)
            ->set('data.name', 'Rahim U.')->set('data.phone', '01711111111')
            ->set('data.avatar', [UploadedFile::fake()->image('me.jpg', 300, 300)])
            ->call('save')->assertHasNoErrors();
        $u->refresh();
        $this->assertSame('Rahim U.', $u->name);
        $this->assertSame('01711111111', $u->phone);
        $this->assertNotNull($u->avatar);
        Storage::disk('public')->assertExists($u->avatar);
        $this->assertStringContainsString($u->avatar, $u->getFilamentAvatarUrl());

        // ইমেইল বদল: পাসওয়ার্ড ছাড়া নয়, ভুল পাসওয়ার্ডে নয়, অন্যের ইমেইল/ফোন নয়
        Livewire::test(MyProfile::class)->set('data.email', 'new@example.com')->call('save')->assertHasErrors(['data.current_password']);
        Livewire::test(MyProfile::class)->set('data.email', 'new@example.com')->set('data.current_password', 'wrong')->call('save')->assertHasErrors(['data.current_password']);
        Livewire::test(MyProfile::class)->set('data.email', 'taken@example.com')->set('data.current_password', 'oldpass123')->call('save')->assertHasErrors(['data.email']);
        Livewire::test(MyProfile::class)->set('data.phone', '01700000099')->call('save')->assertHasErrors(['data.phone']);
        $this->assertSame('rahim@example.com', $u->fresh()->email);

        Livewire::test(MyProfile::class)->set('data.email', 'New@Example.com')->set('data.current_password', 'oldpass123')->call('save')->assertHasNoErrors();
        $this->assertSame('new@example.com', $u->fresh()->email);
    }

    public function test_change_password_rules_and_success(): void
    {
        $u = $this->staff();
        $this->actingAs($u);
        $page = fn (string $current, string $new, ?string $confirm = null) => Livewire::test(ChangePassword::class)
            ->set('data.current', $current)->set('data.password', $new)->set('data.password_confirmation', $confirm ?? $new)->call('save');

        $page('wrong-pass1', 'newpass456')->assertHasErrors(['data.current']);
        $page('oldpass123', 'short1')->assertHasErrors(['data.password']);
        $page('oldpass123', 'onlyletters')->assertHasErrors(['data.password']);
        $page('oldpass123', 'newpass456', 'newpass457')->assertHasErrors(['data.password_confirmation']);
        $page('oldpass123', 'oldpass123')->assertHasErrors(['data.password']);
        $this->assertTrue(Hash::check('oldpass123', $u->fresh()->password));

        $page('oldpass123', 'newpass456')->assertHasNoErrors()->assertNotified('Password changed');
        $this->assertTrue(Hash::check('newpass456', $u->fresh()->password));

        // নতুন পাসওয়ার্ডে লগইন হয়
        auth()->logout();
        $this->assertTrue(auth()->attempt(['email' => 'rahim@example.com', 'password' => 'newpass456']));
    }

    public function test_wrong_current_password_is_rate_limited(): void
    {
        $this->actingAs($this->staff());
        for ($i = 0; $i < ChangePassword::MAX_TRIES; $i++) {
            Livewire::test(ChangePassword::class)->set('data.current', 'bad'.$i)->set('data.password', 'newpass456')->set('data.password_confirmation', 'newpass456')->call('save');
        }
        Livewire::test(ChangePassword::class)->set('data.current', 'oldpass123')->set('data.password', 'newpass456')->set('data.password_confirmation', 'newpass456')
            ->call('save')->assertHasErrors(['data.current']);
        $this->assertTrue(Hash::check('oldpass123', auth()->user()->fresh()->password));
    }

    public function test_cashier_can_open_profile_pages_and_vendor_panel_has_them(): void
    {
        Modules::save(['pos' => true]);
        $this->actingAs($this->staff(User::ROLE_CASHIER));
        $this->get(MyProfile::getUrl())->assertOk()->assertSee('My profile');
        $this->get(ChangePassword::getUrl())->assertOk()->assertSee('Confirm new password');
        $this->get(Dashboard::getUrl())->assertRedirect();

        $this->assertSame('/vendor/profile', parse_url(\App\Filament\Vendor\Pages\Account\MyProfile::getUrl(panel: 'vendor'), PHP_URL_PATH));
        $this->assertSame('/vendor/profile/password', parse_url(\App\Filament\Vendor\Pages\Account\ChangePassword::getUrl(panel: 'vendor'), PHP_URL_PATH));
    }
}
