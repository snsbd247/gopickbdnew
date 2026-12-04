<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Theme\ThemeColors;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** মোবাইল অ্যাডমিন (v1.13.0): নিচের ট্যাব বার, টপবারে লোগো, ছবিসহ সাম্প্রতিক অর্ডার, থিমের রং */
class MobileAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function admin(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    public function test_dashboard_has_mobile_tabs_brand_and_recent_list(): void
    {
        $html = $this->actingAs($this->admin(User::ROLE_SUPER_ADMIN))->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString('class="nr-mtabs"', $html);
        $this->assertStringNotContainsString('class="nr-topbar-brand"', $html); // টপবারে লোগো নেই (মালিকের নির্দেশ)
        $this->assertMatchesRegularExpression('#shop-admin\.css\?v=[0-9a-f]{10}#', $html); // CSS-এর লিংকে ফাইলের হ্যাশ
        $this->assertStringContainsString('class="nr-recent-m"', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*/admin/orders"[^>]*>\s*<svg#', $html);
        $this->assertStringContainsString('>More<', $html);
        // মালিকের নমুনা (v1.13.7): চতুর্থ ট্যাব Landing Page, Quick Actions-এর ক্রম
        $tabs = \Illuminate\Support\Str::between($html, 'class="nr-mtabs"', '</nav>');
        $this->assertStringContainsString('Landing Page', $tabs);
        $this->assertStringContainsString('nr-hero-leaf', $html);
        $this->assertStringContainsString('nr-range-m', $html);
        $qa = \Illuminate\Support\Str::after($html, 'class="nr-qa"');
        $pos = array_map(fn ($t) => strpos($qa, $t.'</a>'), ['Add Product', 'Landing Page', 'New Order', 'Courier Booking']);
        $this->assertNotContains(false, $pos);
        $this->assertSame($pos, collect($pos)->sort()->values()->all());
        // চার্টে আর গোলাপি রং hardcode নেই
        $this->assertStringNotContainsString('#D6326E', $html);
        $this->assertStringNotContainsString('#E2457E', $html);
    }

    public function test_tabs_follow_role_and_shareholder_gets_no_create_buttons(): void
    {
        $html = $this->actingAs($this->admin(User::ROLE_ORDER_STAFF))->get('/admin')->assertOk()->getContent();
        $tabs = \Illuminate\Support\Str::between($html, 'class="nr-mtabs"', '</nav>');
        $this->assertStringContainsString('Orders', $tabs);
        $this->assertStringNotContainsString('Products', $tabs); // ক্যাটালগে ঢোকার অনুমতি নেই

        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin(User::ROLE_SHAREHOLDER))->get('/admin')->assertOk()->getContent();
        $this->assertStringNotContainsString('/admin/products/create', $html);
        $this->assertStringNotContainsString('/admin/orders/create', $html);
    }

    public function test_avatar_and_source_colour_follow_theme(): void
    {
        app(ThemeColors::class)->save(['brand' => '#1b7f37']);
        $u = User::factory()->create(['name' => 'Rahim']);

        $svg = base64_decode(\Illuminate\Support\Str::after($u->getFilamentAvatarUrl(), 'base64,'));
        $this->assertStringContainsString('fill="#1b7f37"', $svg);

        $rows = app(\App\Services\Report\DashboardData::class)->sources('month')['rows'];
        foreach ($rows as $r) {
            $this->assertMatchesRegularExpression('/^#[0-9a-fA-F]{6}$/', $r['color']);
        }
    }

    public function test_login_page_has_no_tab_bar_and_pos_has_mobile_header(): void
    {
        $this->get('/admin/login')->assertOk()->assertDontSee('class="nr-mtabs"', false);

        \App\Support\Modules::save(['pos' => true]);
        $html = $this->actingAs($this->admin(User::ROLE_SUPER_ADMIN))->get(\App\Filament\Pages\Pos\PointOfSale::getUrl())->assertOk()->getContent();
        $this->assertStringContainsString('class="pos-mhead"', $html);
        $this->assertStringNotContainsString('class="nr-mtabs"', $html); // POS-এ নিচে Pay বার, ট্যাব নয়
    }
}
