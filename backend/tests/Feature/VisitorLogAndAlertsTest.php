<?php

namespace Tests\Feature;

use App\Filament\Pages\Visitors;
use App\Livewire\NewOrderAlert;
use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Product;
use App\Models\User;
use App\Services\Order\OrderService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** মালিকের নির্দেশ (2026-12-02): ভিজিটর IP লগ, নতুন অর্ডারের পপ-আপ, ক্যাটাগরি টিক-মার্ক, সাইডবার অ্যাকর্ডিয়ন */
class VisitorLogAndAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->admin->assignRole(User::ROLE_MANAGER);
    }

    private function order(array $meta = []): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);
        $p = Product::factory()->create(['price' => 1000, 'stock' => 10]);

        return app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => '0171'.random_int(1000000, 9999999), 'address' => 'Mirpur 10, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE, $meta);
    }

    public function test_visit_log_stores_ip_source_and_browser(): void
    {
        $ua = 'Mozilla/5.0 (Linux; Android 13) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36';
        $this->withHeaders(['User-Agent' => $ua])->withServerVariables(['REMOTE_ADDR' => '103.10.20.30'])
            ->postJson('/api/visit', ['vid' => 'vvvvvvvv-1', 'sid' => 'ssssssss-1', 'path' => '/category/cosmetics', 'referrer' => 'https://www.google.com/search?q=x'])->assertOk();
        $this->withHeaders(['User-Agent' => $ua])->withServerVariables(['REMOTE_ADDR' => '103.10.20.30'])
            ->postJson('/api/visit', ['vid' => 'vvvvvvvv-1', 'sid' => 'ssssssss-1', 'path' => '/product/kantha'])->assertOk();
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 HeadlessChrome/120'])->postJson('/api/visit', ['vid' => 'vvvvvvvv-2', 'sid' => 'ssssssss-2', 'path' => '/'])->assertOk();

        $this->assertSame(2, PageView::count());
        $v = PageView::orderBy('id')->first();
        $this->assertSame(['103.10.20.30', 'google', 'Chrome', 'Android', 'https://www.google.com/search?q=x'], [$v->ip, $v->source, $v->browser, $v->os, $v->referrer]);

        $this->actingAs($this->admin);
        Livewire::test(Visitors::class)
            ->assertSee('Visitor log')->assertSee('Top IP addresses')->assertSee('103.10.20.30')->assertSee('/product/kantha')
            ->call('filterIp', '103.10.20.30')->assertSet('tableSearch', '103.10.20.30')
            ->assertCanSeeTableRecords(PageView::all());
    }

    public function test_new_order_popup_and_bell_notification(): void
    {
        $this->actingAs($this->admin);
        $alert = Livewire::test(NewOrderAlert::class);

        $other = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $other->assignRole(User::ROLE_MANAGER);
        $noRole = User::factory()->create(['type' => User::TYPE_ADMIN]); // Orders দেখার অনুমতি নেই → খবরও নয়
        $own = $this->order(['created_by' => $this->admin->id]);   // নিজের বানানো → নিজেকে পপ-আপ নয়
        $alert->call('check')->assertNotDispatched('nr-new-order');

        $o = $this->order();
        $alert->call('check')->assertDispatched('nr-new-order')->assertSet('lastId', $o->id);
        $this->assertStringContainsString('New order #'.$o->order_no, json_encode(session('filament.notifications')));
        $alert->call('check')->assertSet('lastId', $o->id); // একই অর্ডারে আবার নয়

        // বেলে ইতিহাস: ওয়েবসাইট অর্ডার → সবাই; নিজের বানানো → নির্মাতা বাদে
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(2, $other->notifications()->count());
        $this->assertSame(0, $noRole->notifications()->count());
        $this->assertStringContainsString('/admin/orders/'.$own->id, json_encode($other->notifications()->pluck('data'), JSON_UNESCAPED_SLASHES));
    }

    public function test_products_api_filters_by_several_categories(): void
    {
        $main = Category::factory()->create(['slug' => 'cosmetics']);
        $a = Category::factory()->create(['slug' => 'hair-care', 'parent_id' => $main->id]);
        $b = Category::factory()->create(['slug' => 'lip-care', 'parent_id' => $main->id]);
        $c = Category::factory()->create(['slug' => 'face-care', 'parent_id' => $main->id]);
        $pa = Product::factory()->create(['category_id' => $a->id]);
        $pb = Product::factory()->create(['category_id' => $b->id]);
        Product::factory()->create(['category_id' => $c->id]);

        $ids = collect($this->getJson('/api/products?category=cosmetics&cats=hair-care,lip-care')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$pa->id, $pb->id], $ids);
        $this->assertCount(3, $this->getJson('/api/products?category=cosmetics')->json('data'));
        $this->assertCount(0, $this->getJson('/api/products?cats=nope')->json('data'));
    }

    public function test_sidebar_accordion_keeps_only_active_group_open(): void
    {
        $this->actingAs($this->admin)->get(\App\Filament\Pages\StockLevels::getUrl())->assertOk()
            ->assertSee('nrSidebarGroups', false)
            ->assertSee('localStorage.setItem(\'collapsedGroups\'', false);
        $html = $this->get(\App\Filament\Pages\StockLevels::getUrl())->getContent();
        $seg = substr($html, strpos($html, "setItem('collapsedGroups'"));
        $seg = substr($seg, 0, strpos($seg, 'nrSidebarGroups'));
        $this->assertStringNotContainsString('Inventory', $seg);
        $this->assertStringContainsString('Reports', $seg);
    }
}
