<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ModuleSettings;
use App\Filament\Pages\Pos\PointOfSale;
use App\Filament\Pages\SettingsHub;
use App\Filament\Resources\DeliveryZoneResource;
use App\Filament\Resources\LandingPageResource;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ShipmentResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Support\SalesChannels;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** ব্যবসার ধরন: শুধু অনলাইন / শুধু POS / মার্কেটপ্লেস / সব একসাথে (plan.md §১৪.গ) */
class BusinessModesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function admin(): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);

        return $u;
    }

    private function mode(string $mode): void
    {
        Modules::save(Modules::modeStates($mode));
    }

    public function test_presets_dependencies_and_at_least_one_sales_channel(): void
    {
        // ডিফল্ট: শুধু অনলাইন দোকান
        $this->assertSame('online', Modules::currentMode());

        foreach (array_keys(Modules::MODES) as $mode) {
            $this->mode($mode);
            $this->assertSame($mode, Modules::currentMode(), $mode);
        }
        // বিশেষ ব্যবসার মডিউল (Garage) অন্য ধরনে গেলে বন্ধ হয়
        $this->mode('garage');
        $this->assertTrue(Modules::enabled('garage'));
        $this->mode('pos');
        $this->assertFalse(Modules::enabled('garage'));

        // দুটোই বন্ধ করা যায় না
        $this->assertNotNull(Modules::validate(['storefront' => false, 'pos' => false]));
        $this->assertNotNull(Modules::validate(['storefront' => false, 'pos' => true, 'landing_pages' => true]));
        $this->assertNull(Modules::validate(['storefront' => false, 'pos' => true, 'landing_pages' => false, 'multivendor' => true]));

        // ভুল সেভ হলেও (যেমন পুরনো ডাটা) নির্ভরতা মানা হয়
        Modules::save(['storefront' => false, 'pos' => false, 'landing_pages' => true]);
        $this->assertTrue(Modules::enabled('storefront'));
        Modules::save(['storefront' => false, 'pos' => true, 'landing_pages' => true, 'multivendor' => false]);
        $this->assertFalse(Modules::enabled('landing_pages'));
        $this->assertSame('pos', Modules::currentMode());
    }

    public function test_pos_only_closes_the_online_store_keeps_data_and_sends_visitors_to_admin_login(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 5]);
        $zone = \App\Models\DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);
        $order = app(\App\Services\Order\OrderService::class)->place([
            'name' => 'Rina', 'phone' => '01911000001', 'address' => 'House 4, Road 8, Banani, Dhaka', 'delivery_zone_id' => $zone->id,
            'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE);
        $set = app(SettingsRepository::class);
        $set->set('general.site_name', 'Test Shop');
        $set->set('general.address_en', 'House 1, Road 2');
        $set->set('general.phone', '01700000000');
        $set->set('general.opening_hours', 'Sat–Thu 10–9');
        $set->set('general.map_url', 'https://maps.example.com/x');
        $set->set('general.facebook_url', 'javascript:alert(1)');

        $this->mode('pos');

        // স্টোরফ্রন্ট API বন্ধ, webhook/callback খোলা থাকে
        $this->getJson('/api/products')->assertNotFound();
        $this->postJson('/api/checkout', [])->assertNotFound();
        $this->getJson('/api/bootstrap')->assertNotFound();

        // ওয়েবসাইট নয়: সোজা অ্যাডমিন লগইন (মালিক 2026-12-24)
        $this->get('/')->assertRedirect('/admin/login');
        $this->get('/product/'.$p->slug)->assertRedirect('/admin/login');
        $this->get('/lp/some-offer')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
        $this->get('/robots.txt')->assertSee("Disallow: /\n", false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/product/');
        $this->get('/feeds/facebook.csv')->assertNotFound();

        // অ্যাডমিন: অনলাইনের অংশ লুকানো আর বন্ধ, POS খোলা
        $this->actingAs($this->admin());
        $this->get(ShipmentResource::getUrl())->assertNotFound();
        $this->get(DeliveryZoneResource::getUrl())->assertNotFound();
        $this->get(OrderResource::getUrl('create'))->assertNotFound();
        $this->get(LandingPageResource::getUrl())->assertNotFound();
        $this->get(OrderResource::getUrl())->assertOk()->assertDontSee('Create Order');
        $this->get(PointOfSale::getUrl())->assertOk();
        $this->get(Dashboard::getUrl())->assertOk()->assertSee('Open shifts')->assertSee('Open POS')
            ->assertSee('Shop counters')->assertDontSee('Courier Booking')->assertDontSee('Orders by Source');
        $this->get(SettingsHub::getUrl())->assertOk()->assertDontSee('Delivery charges');
        $this->assertTrue(SalesChannels::blocked(ShipmentResource::class));

        // আবার অনলাইন চালু: সব আগের মতো, ডাটা অক্ষত
        $this->mode('online_pos');
        $this->getJson('/api/products')->assertOk()->assertSee($p->slug);
        $this->get(ShipmentResource::getUrl())->assertOk();
        $this->get(Dashboard::getUrl())->assertOk()->assertSee('Orders by Source')->assertSee('Courier Booking');
        $this->assertTrue(Order::whereKey($order->id)->exists());
        $this->assertFalse(SalesChannels::blocked(ShipmentResource::class));
    }

    public function test_only_platform_owner_sets_business_type_and_bad_combinations_are_refused(): void
    {
        $owner = $this->admin();
        $owner->forceFill(['is_platform_owner' => true, 'is_developer' => true])->save();
        $this->actingAs($this->admin())->get(ModuleSettings::getUrl())->assertForbidden();

        $this->actingAs($owner);
        Livewire::test(ModuleSettings::class)
            ->assertSet('data.business_mode', 'online')
            ->set('data.business_mode', 'pos')
            ->assertSet('data.storefront', false)->assertSet('data.pos', true)->assertSet('data.landing_pages', false)
            ->call('save');
        $this->assertSame('pos', Modules::currentMode());

        // দুটোই বন্ধ → সেভ হয় না
        Livewire::test(ModuleSettings::class)->set('data.pos', false)->assertSet('data.business_mode', 'custom')->call('save');
        $this->assertTrue(Modules::enabled('pos'));

        // POS + ভেন্ডর (অনলাইন ছাড়া) চলে
        Livewire::test(ModuleSettings::class)->set('data.multivendor', true)->call('save');
        $this->assertTrue(Modules::enabled('multivendor'));
        $this->assertFalse(Modules::enabled('storefront'));
    }

    public function test_installer_mode_option(): void
    {
        $this->artisan('app:install', [
            '--shop' => 'Counter Shop', '--phone' => '01700000001', '--admin-email' => 'c@example.com',
            '--admin-password' => 'secret123', '--owner-email' => 'o@example.com', '--mode' => 'pos', '--no-interaction' => true,
        ])->assertSuccessful();
        $this->assertSame('pos', Modules::currentMode());
        $this->assertTrue(Modules::enabled('accounting'));
        $this->assertFalse(Modules::enabled('garage'));
    }
}
