<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Modules;
use App\Support\Permissions;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * মালিক 2026-12-24 (erp.trnetbd.com): "মডিউল বন্ধ করে রেখেছি তার পর ও মেন্যু তে দেখা যাচ্ছে"।
 * Developer যে মডিউল বন্ধ রাখে, তার কোনো পেজ মেনুতে দেখায় না আর খোলাও যায় না — Super Admin-এর জন্যও।
 */
class DisabledModulesHiddenTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $this->owner = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_active' => true]);
        $this->owner->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function allOnExcept(string ...$off): void
    {
        $states = array_map(fn () => true, array_filter(Modules::ALL, fn ($m) => $m[3] === null));
        foreach ($off as $k) {
            $states[$k] = false;
        }
        Modules::save($states);
        \App\Support\Branches::flush();
    }

    public function test_every_area_of_a_disabled_module_is_closed_even_for_super_admin(): void
    {
        $byModule = [];
        foreach (Permissions::areas() as $key => $a) {
            if ($a[2]) {
                $byModule[$a[2]][$key] = $a[3];
            }
        }
        $this->assertNotEmpty($byModule);

        foreach ($byModule as $module => $areas) {
            $this->allOnExcept($module === 'pos' ? 'pos' : $module);
            foreach ($areas as $key => $classes) {
                $this->assertFalse(Permissions::can($key), "$key is open with $module off");
                foreach ($classes as $class) {
                    $this->assertFalse($class::canAccess(), class_basename($class)." opens with module $module off");
                }
            }
        }

        // চালু থাকলে Super Admin সব পায়
        $this->allOnExcept();
        $this->assertTrue(Permissions::can('cancellations'));
        $this->assertTrue(\App\Filament\Resources\OrderCancellationResource::canAccess());
    }

    public function test_shop_only_menu_has_no_links_of_disabled_modules(): void
    {
        // erp.trnetbd.com-এর মতো: অনলাইন স্টোর আর বেশ কিছু মডিউল বন্ধ
        $off = ['storefront', 'landing_pages', 'wallet', 'loose', 'branches', 'auto_call', 'vat_mushak', 'production', 'riders', 'wholesale',
            'helpdesk', 'preorder', 'customer_app', 'gift_cards', 'more_couriers', 'more_gateways', 'offline_sync'];
        $this->allOnExcept(...$off);

        $html = $this->get('/admin')->assertOk()->getContent();

        $hidden = [];
        foreach (Permissions::areas() as $a) {
            if ($a[2] && in_array($a[2], $off, true)) {
                foreach ($a[3] as $class) {
                    $hidden[] = $class;
                }
            }
        }
        foreach (array_unique($hidden) as $class) {
            $url = parse_url($class::getUrl(), PHP_URL_PATH);
            $this->assertStringNotContainsString('href="'.url($url).'"', $html, class_basename($class).' is still in the menu');
        }
        // চালু মডিউলের মেনু থাকে
        $this->assertStringContainsString(e(url(parse_url(\App\Filament\Pages\Pos\PointOfSale::getUrl(), PHP_URL_PATH))), $html);

        // মালিক 2026-12-24: অনলাইন স্টোর বন্ধ — "Online orders" গ্রুপ আর "Visit Website" কোথাও নেই
        $orders = 'href="'.url('/admin/orders').'"';
        $this->assertStringNotContainsString('Online orders', $html);
        $this->assertStringNotContainsString($orders, $html);
        $this->assertStringNotContainsString('Visit Website', $html);
        $this->assertStringNotContainsString('Visit website', $html);
        // কিন্তু অর্ডারের পাতা খোলা যায় (POS/রিটার্নের লিংক) আর দোকানের বিক্রি মেনুতে থাকে
        $this->get('/admin/orders')->assertOk();
        $this->assertStringContainsString('href="'.url('/admin/sales').'"', $html);

        // অনলাইন স্টোর চালু থাকলে সব ফিরে আসে
        $this->allOnExcept();
        $html = $this->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('Online orders', $html);
        $this->assertStringContainsString($orders, $html);
        $this->assertStringContainsString('Visit Website', $html);
    }
}
