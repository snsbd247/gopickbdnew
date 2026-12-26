<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * অ্যাডমিন মেনুর ওপরে লোগোর পাশের নাম (মালিক 2026-12-23): কোডে লেখা "Smart POS 365" আর নয় —
 * ডিফল্ট কোম্পানির নাম, চাইলে General settings থেকে কাস্টম নাম; সবসময় এক লাইনে, বড় হলে ফন্ট ছোট।
 */
class AdminBrandNameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(SettingsRepository::class)->set('general.site_name', 'Rongin Bazar');
    }

    private function admin(): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);

        return $u;
    }

    /** সাইডবার বা লগইন পেজে লোগোর পাশের লেখা */
    private function brandText(string $html): string
    {
        $this->assertSame(1, preg_match('/<span class="nr-brand-name"[^>]*>([^<]*)<\/span>/', $html, $m), 'brand name missing');

        return html_entity_decode(trim($m[1]));
    }

    public function test_default_is_the_company_name_in_the_sidebar_and_on_the_login_page(): void
    {
        $this->assertSame('Rongin Bazar', Brand::adminName());
        $this->assertSame('Rongin Bazar', $this->brandText($this->get('/admin/login')->assertOk()->getContent()));

        $this->actingAs($this->admin());
        $html = $this->get('/admin')->assertOk()->assertSee('nr-brand-app', false)->getContent();
        $this->assertSame('Rongin Bazar', $this->brandText($html));
        $this->assertStringNotContainsString('>Smart POS 365</span>', $html);
        // এক লাইনে রাখার স্ক্রিপ্ট (ফন্ট ছোট করে) আর লগইন ফর্মে Livewire যেন ছোট-করা ফন্ট না মোছে
        $this->assertStringContainsString('new ResizeObserver(fit)', $html);
        $this->assertStringContainsString('class="nr-brand nr-brand-app" wire:ignore', $html);
    }

    public function test_custom_name_from_general_settings_and_back_to_the_company_name(): void
    {
        $this->actingAs($this->admin());
        $s = app(SettingsRepository::class);

        Livewire::test(GeneralSettings::class)
            ->assertSet('data.admin_brand', 'company')
            ->assertSee('Company name (Rongin Bazar)')
            ->assertFormFieldIsHidden('admin_brand_text')
            ->set('data.phone', '01700000000')
            ->set('data.admin_brand', 'custom')
            ->assertFormFieldIsVisible('admin_brand_text')
            ->call('save')->assertHasErrors(['data.admin_brand_text' => 'required'])
            ->set('data.admin_brand_text', '  Smart POS 365  ')
            ->call('save')->assertHasNoErrors();

        $this->assertSame(['custom', 'Smart POS 365'], [$s->get(Brand::ADMIN_NAME_MODE), $s->get(Brand::ADMIN_NAME)]);
        $this->assertSame('Smart POS 365', $this->brandText($this->get('/admin')->getContent()));

        // আবার কোম্পানির নাম — কাস্টম লেখাটা থেকে যায়, পরে আবার বাছা যায়
        Livewire::test(GeneralSettings::class)
            ->assertSet('data.admin_brand', 'custom')->assertSet('data.admin_brand_text', 'Smart POS 365')
            ->set('data.admin_brand', 'company')->call('save')->assertHasNoErrors();

        $this->assertNull($s->get(Brand::ADMIN_NAME_MODE));
        $this->assertSame('Smart POS 365', $s->get(Brand::ADMIN_NAME));
        $this->assertSame('Rongin Bazar', $this->brandText($this->get('/admin')->getContent()));
    }

    public function test_long_and_empty_custom_names_and_the_seller_panel(): void
    {
        $s = app(SettingsRepository::class);

        // বিক্রেতার প্যানেলে সবসময় দোকানের নাম + Seller Panel, অ্যাডমিনের কাস্টম নাম নয়
        $s->set(Brand::ADMIN_NAME_MODE, 'custom');
        $s->set(Brand::ADMIN_NAME, 'Rongin Bazar Fashion & Lifestyle');
        Modules::save(['multivendor' => true]);
        $vendor = $this->get('/vendor/login')->assertOk()->assertSee('Seller Panel')->getContent();
        $this->assertSame('Rongin Bazar', $this->brandText($vendor));

        // বড় নাম: এক লাইনেই, পুরো নাম মাউস রাখলে (title)
        $this->actingAs($this->admin());
        $html = $this->get('/admin')->assertOk()->assertSee('title="Rongin Bazar Fashion &amp; Lifestyle"', false)->getContent();
        $this->assertSame('Rongin Bazar Fashion & Lifestyle', $this->brandText($html));

        // কাস্টম বাছা কিন্তু লেখা খালি → কোম্পানির নাম
        $s->set(Brand::ADMIN_NAME, '   ');
        $this->assertSame('Rongin Bazar', Brand::adminName());
    }

    /** Main logo (wide) থাকলে মেনুতে শুধু লোগো, নাম নয়; না থাকলে শুধু নাম, গোল লোগো নয় (মালিক 2026-12-26) */
    public function test_wide_logo_alone_or_name_alone(): void
    {
        $s = app(SettingsRepository::class);
        $s->set(Brand::LOGO_ROUND, 'branding/round.png');
        $this->actingAs($this->admin());
        $html = $this->get('/admin')->assertOk()->getContent();
        $this->assertSame('Rongin Bazar', $this->brandText($html));
        $this->assertStringNotContainsString('border-radius: 999px; object-fit: cover; background: #fff', $html); // মেনুতে গোল লোগো নয়

        $s->set(Brand::LOGO, 'branding/wide.png');
        $html = $this->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('nr-brand-logo-only', $html);
        $this->assertStringContainsString('branding/wide.png', $html);
        $this->assertStringNotContainsString('<span class="nr-brand-name"', $html);
    }
}
