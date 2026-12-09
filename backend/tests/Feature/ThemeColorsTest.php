<?php

namespace Tests\Feature;

use App\Filament\Pages\SettingsHub;
use App\Filament\Pages\ThemeSettings;
use App\Models\User;
use App\Services\Theme\ThemeColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** মালিকের নির্দেশ (2026-12-02): পুরো ওয়েবসাইটের রং অ্যাডমিন থেকে */
class ThemeColorsTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_MANAGER);

        return $u;
    }

    public function test_defaults_send_no_override_and_saved_colours_make_shades(): void
    {
        $t = app(ThemeColors::class);
        $this->assertSame('', $t->styleTag());

        $t->save(['brand' => '#1D4ED8', 'ink' => 'red', 'sale' => '#e8175d']); // ভুল রং বাদ, ডিফল্টের সমান রং সেভ হয় না
        $this->assertSame(['brand' => '#1d4ed8'], json_decode(app(\App\Services\Settings\SettingsRepository::class)->get(ThemeColors::KEY), true));

        $v = $t->variables();
        $this->assertSame('#1d4ed8', $v['brand']);
        $this->assertArrayHasKey('line', $v);          // শেড বানানো হয়েছে
        $this->assertArrayNotHasKey('ink', $v);        // যা বদলায়নি তা যায় না
        $this->assertStringContainsString('--color-brand:#1d4ed8', $t->styleTag());

        $t->reset();
        $this->assertSame('', $t->styleTag());
    }

    public function test_storefront_html_carries_theme_in_head(): void
    {
        if (! is_file(public_path('app/index.html'))) {
            $this->markTestSkipped('storefront build missing');
        }
        $this->get('/')->assertOk()->assertDontSee('id="nr-theme"', false);

        app(ThemeColors::class)->save(['brand' => '#0f766e']);
        $html = $this->get('/lp/anything')->getContent();
        $this->assertMatchesRegularExpression('#<style id="nr-theme">:root\{[^<]*--color-brand:\#0f766e[^<]*\}</style>(<script>[^<]*</script>)?</head>#', $html);
    }

    public function test_admin_theme_page_saves_warns_and_resets(): void
    {
        $this->actingAs($this->manager());
        $this->get(SettingsHub::getUrl())->assertOk()->assertSee('Theme colors');
        $this->get(ThemeSettings::getUrl())->assertOk()->assertSee('Preview')->assertSee('Main colour');

        Livewire::test(ThemeSettings::class)
            ->set('data.brand', '#fde68a') // খুব হালকা → সাদা লেখা পড়া যাবে না
            ->assertSee('hard to read')
            ->call('save')->assertHasNoErrors();
        $this->assertSame('#fde68a', app(ThemeColors::class)->all()['brand']);

        Livewire::test(ThemeSettings::class)->set('data.brand', 'not-a-colour')->call('save')->assertHasErrors(['data.brand']);

        Livewire::test(ThemeSettings::class)->callAction('reset')->assertSet('data.brand', '#8f2252');
        $this->assertSame(ThemeColors::defaults(), app(ThemeColors::class)->all());
    }

    public function test_admin_panel_and_prints_follow_the_main_colour(): void
    {
        $this->actingAs($this->manager());
        // ডিফল্টে অ্যাডমিনে কোনো override নেই
        $this->get('/admin')->assertOk()->assertDontSee('nr-admin-theme', false);

        app(ThemeColors::class)->save(['brand' => '#1e8e3e', 'brand_dark' => '#0f5c2a']);
        $this->assertSame('#1e8e3e', ThemeColors::brand());
        $html = $this->get('/admin')->assertOk()->assertSee('nr-admin-theme', false)->getContent();
        $this->assertStringContainsString('--nr-primary:#1e8e3e', $html);
        $this->assertStringContainsString('--nr-maroon-2:#0f5c2a', $html);
    }

    public function test_contrast_helper(): void
    {
        $this->assertSame(21.0, ThemeColors::contrast('#000000', '#ffffff'));
        $this->assertGreaterThan(4.5, ThemeColors::contrast('#8f2252', '#ffffff'));
        $this->assertSame('#808080', ThemeColors::mix('#ffffff', '#000000', 0.5));
    }

    public function test_admin_panel_can_switch_to_monochrome_without_touching_the_website(): void
    {
        $theme = app(\App\Services\Theme\ThemeColors::class);
        $settings = app(\App\Services\Settings\SettingsRepository::class);
        $this->assertFalse(\App\Services\Theme\ThemeColors::adminMono());

        $settings->set(\App\Services\Theme\ThemeColors::ADMIN_STYLE, 'mono');
        $this->assertTrue(\App\Services\Theme\ThemeColors::adminMono());
        $this->assertSame('#27272a', \App\Services\Theme\ThemeColors::adminBrand());
        $css = $theme->adminStyleTag();
        $this->assertStringContainsString('--nr-primary:#27272a', $css);
        $this->assertStringContainsString('.nr-qa a', $css);
        // ওয়েবসাইটের রং বদলায় না
        $this->assertSame(\App\Services\Theme\ThemeColors::defaults()['brand'], \App\Services\Theme\ThemeColors::brand());
        $this->assertSame('', $theme->styleTag());

        // আগের মতো (ব্যাকআপ/ফেরত): সেটিং মুছলে ব্র্যান্ডের রং
        $settings->set(\App\Services\Theme\ThemeColors::ADMIN_STYLE, null);
        $this->assertFalse(\App\Services\Theme\ThemeColors::adminMono());
        $this->assertSame('', $theme->adminStyleTag());
    }

    public function test_admin_can_switch_website_between_boxed_and_full_width(): void
    {
        if (! is_file(public_path('app/index.html'))) {
            $this->markTestSkipped('storefront build missing');
        }
        $this->actingAs($this->manager());
        $this->assertFalse(ThemeColors::fullWidth());
        $this->get(ThemeSettings::getUrl())->assertOk()->assertSee('Website layout');
        $this->get('/lp/anything')->assertOk()->assertDontSee('data-layout="full"', false);

        Livewire::test(ThemeSettings::class)->assertSet('data.layout', 'boxed')
            ->set('data.layout', 'full')->call('save')->assertHasNoErrors();
        $this->assertTrue(ThemeColors::fullWidth());
        $this->get('/lp/anything')->assertOk()->assertSee('<html data-layout="full"', false);

        Livewire::test(ThemeSettings::class)->assertSet('data.layout', 'full')
            ->set('data.layout', 'boxed')->call('save')->assertHasNoErrors();
        $this->assertFalse(ThemeColors::fullWidth());
        $this->get('/lp/anything')->assertOk()->assertDontSee('data-layout="full"', false);
    }
}
