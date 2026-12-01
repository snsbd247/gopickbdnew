<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Marketing\ConversionsApi;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Report\ReportService;
use App\Services\Seo\MetaInjector;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MarketingAndReportsTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;
    private SettingsRepository $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([MessageTemplateSeeder::class, RolesSeeder::class]);
        $this->s = app(SettingsRepository::class);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
    }

    private function capi(string $on = 'placed'): void
    {
        $this->s->set('marketing.pixel_id', '1234567890');
        $this->s->set('marketing.capi_token', 'CAPI-SECRET', encrypted: true);
        $this->s->set('marketing.purchase_on', $on);
    }

    private function checkout(string $phone = '01711000222', array $cookies = []): string
    {
        $p = Product::factory()->create(['price' => 1000]);

        return $this->withCredentials()->withUnencryptedCookies($cookies)->postJson('/api/checkout', [
            'name' => 'Rina Akter', 'phone' => $phone, 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'payment_method' => 'cod',
            'items' => [['product_id' => $p->id, 'qty' => 2]],
        ])->assertCreated()->json('order_no');
    }

    /** সরাসরি সার্ভিস দিয়ে ওয়েবসাইট অর্ডার (চেকআউটের rate limit এড়াতে) */
    private function web(string $phone): Order
    {
        return app(OrderService::class)->place([
            'name' => 'Rina Akter', 'phone' => $phone, 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => Product::factory()->create()->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE);
    }

    private function admin(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    public function test_purchase_is_sent_to_conversions_api_with_hashed_data_and_same_event_id(): void
    {
        $this->capi();
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);

        $no = $this->checkout('01711000222', ['_fbp' => 'fb.1.1700000000.111', '_fbc' => 'fb.1.1700000000.abc']);
        $order = Order::where('order_no', $no)->first();

        $this->assertNotNull($order->capi_sent_at);
        $this->assertSame('fb.1.1700000000.111', $order->fbp);
        Http::assertSent(function ($r) use ($no) {
            $e = $r['data'][0];

            return str_contains($r->url(), '/1234567890/events')
                && $r['access_token'] === 'CAPI-SECRET'
                && $e['event_name'] === 'Purchase' && $e['event_id'] === $no
                && $e['user_data']['ph'][0] === hash('sha256', '8801711000222')
                && $e['user_data']['fn'] === hash('sha256', 'rina')
                && $e['user_data']['fbc'] === 'fb.1.1700000000.abc'
                && ! str_contains(json_encode($e), '01711000222')
                && $e['custom_data']['value'] === 2060.0 && $e['custom_data']['currency'] === 'BDT';
        });
        Http::assertSentCount(1);

        // আবার চালালেও দ্বিতীয়বার যায় না
        (new \App\Jobs\SendPurchaseEvent($order->id))->handle(app(ConversionsApi::class));
        Http::assertSentCount(1);
    }

    public function test_risky_and_manual_orders_are_not_sent_and_nothing_without_config(): void
    {
        Http::fake();
        $this->checkout('01711000223'); // কনফিগ নেই
        Http::assertNothingSent();

        $this->capi();
        // risky হিস্ট্রি: ১ ডেলিভারড, ৩ রিটার্ন
        foreach ([Order::DELIVERED, Order::RETURNED, Order::RETURNED, Order::RETURNED] as $st) {
            $this->web('01711000224')->forceFill(['status' => $st, 'capi_sent_at' => now()])->save();
        }
        \App\Models\FraudCheck::query()->delete();
        Http::fake();
        $risky = $this->web('01711000224')->fresh();
        $this->assertSame('risky', $risky->risk_level);
        $this->assertNull($risky->capi_sent_at);

        $manual = app(OrderService::class)->place([
            'name' => 'Phone buyer', 'phone' => '01711000225', 'address' => 'House 9, Road 1, Mirpur, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => Product::factory()->create()->id, 'qty' => 1]],
        ], Order::SOURCE_PHONE, ['created_by' => $this->admin(User::ROLE_ORDER_STAFF)->id]);
        $this->assertNull($manual->fresh()->capi_sent_at);
        Http::assertNothingSent();
    }

    public function test_confirmed_mode_sends_only_when_staff_confirms(): void
    {
        $this->capi('confirmed');
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);

        $order = Order::where('order_no', $this->checkout('01711000226'))->first();
        Http::assertNothingSent();

        app(OrderStatusService::class)->change($order, Order::CONFIRMED);
        Http::assertSentCount(1);
        $this->assertNotNull($order->fresh()->capi_sent_at);
    }

    public function test_public_settings_expose_tracking_ids_but_never_the_token(): void
    {
        $this->capi();
        $this->s->set('marketing.gtm_id', 'GTM-ABC1234');

        $res = $this->getJson('/api/bootstrap')->assertOk();
        $res->assertJsonPath('settings.pixel_id', '1234567890')
            ->assertJsonPath('settings.gtm_id', 'GTM-ABC1234')
            ->assertJsonPath('settings.purchase_on', 'placed')
            ->assertJsonPath('settings.site_name', null);
        $this->assertStringNotContainsString('CAPI-SECRET', $res->getContent());
        $this->assertArrayNotHasKey('capi_token', $res->json('settings'));
    }

    public function test_sitemap_robots_and_facebook_feed(): void
    {
        $live = Product::factory()->create(['price' => 1500, 'sale_price' => 1200]);
        $live->images()->create(['path' => 'products/a.jpg', 'sort' => 0]);
        $draft = Product::factory()->draft()->create();
        $noImage = Product::factory()->create();

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('/product/'.$live->slug.'</loc>', $xml);
        $this->assertStringContainsString('/bn/product/'.$live->slug.'</loc>', $xml);
        $this->assertStringNotContainsString($draft->slug, $xml);

        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Sitemap: '.config('app.url').'/sitemap.xml', $robots);

        $csv = $this->get('/feeds/facebook.csv')->assertOk()->streamedContent();
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        $this->assertSame('id', $rows[0][0]);
        $this->assertCount(2, $rows); // হেডার + ছবিসহ একটা প্রোডাক্ট (ছবি ছাড়া আর ড্রাফট বাদ)
        $this->assertSame((string) $live->id, $rows[1][0]);
        $this->assertSame('1500.00 BDT', $rows[1][5]);
        $this->assertSame('1200.00 BDT', $rows[1][6]);
        $this->assertStringNotContainsString((string) $noImage->slug, $csv);
    }

    public function test_product_page_has_product_json_ld(): void
    {
        $p = Product::factory()->create(['price' => 900, 'name' => ['en' => 'Kantha </script><b>', 'bn' => 'কাঁথা']]);
        $inj = app(MetaInjector::class);
        $html = $inj->inject('<html lang="en"><head><!--app-meta--></head></html>', $inj->resolve('product/'.$p->slug));

        $this->assertMatchesRegularExpression('#<script type="application/ld\+json">(.+?)</script>#', $html);
        preg_match('#<script type="application/ld\+json">(.+?)</script>#', $html, $m);
        $ld = json_decode($m[1], true);
        $this->assertSame('Product', $ld['@type']);
        $this->assertSame('900.00', $ld['offers']['price']);
        $this->assertSame('https://schema.org/InStock', $ld['offers']['availability']);
        $this->assertSame('Kantha </script><b>', $ld['name']);

        $home = $inj->resolve('/');
        $this->assertSame('OnlineStore', $home['jsonld'][0]['@type']);
    }

    public function test_report_numbers_by_source_and_return_rate(): void
    {
        $a = Order::where('order_no', $this->checkout('01711000230'))->first();
        $b = Order::where('order_no', $this->checkout('01711000231'))->first();
        $c = Order::where('order_no', $this->checkout('01711000232'))->first();
        $a->forceFill(['status' => Order::DELIVERED])->save();
        $b->forceFill(['status' => Order::RETURNED])->save();
        $c->forceFill(['status' => Order::CANCELLED])->save();
        $this->checkout('01711000233'); // pending

        $r = new ReportService(now()->toDateString(), now()->toDateString());
        $sum = $r->summary();
        $this->assertSame(4, $sum['orders']);
        $this->assertSame(1, $sum['delivered']);
        $this->assertEquals(50.0, $sum['return_rate']);
        $this->assertEquals(2 * 2060, $sum['sales']); // delivered + pending (বাতিল/রিটার্ন বাদ)

        $web = $r->bySource()->firstWhere('source', 'Website');
        $this->assertSame(4, $web['orders']);
        $this->assertSame(1, $web['cancelled']);
        $this->assertSame(2 * 2, $r->byProduct()->sum('qty'));
        $this->assertCount(1, $r->daily());
    }

    public function test_reports_page_access_and_csv_downloads(): void
    {
        $this->checkout('01711000240');
        $staff = $this->admin(User::ROLE_ORDER_STAFF);
        $this->actingAs($staff)->get(Reports::getUrl())->assertForbidden();

        $manager = $this->admin(User::ROLE_MANAGER);
        $this->actingAs($manager)->get(Reports::getUrl())->assertOk()->assertSee('By source')->assertSee('Website');

        Livewire::test(Reports::class)->callAction('csv')->assertFileDownloaded();
        Livewire::test(ListOrders::class)->callAction('exportCsv')->assertFileDownloaded();

        // অর্ডার স্টাফ এক্সপোর্ট বাটন দেখে না (কাস্টমারের ফোন নম্বর থাকে)
        $this->actingAs($staff);
        Livewire::test(ListOrders::class)->assertActionHidden('exportCsv');
    }

    public function test_dashboard_widgets_render(): void
    {
        $this->checkout('01711000250');
        $p = Product::factory()->create(['stock' => 2, 'name' => ['en' => 'Almost gone', 'bn' => 'প্রায় শেষ']]);
        $this->actingAs($this->admin(User::ROLE_SUPER_ADMIN));

        Livewire::test(\App\Filament\Widgets\OrderStats::class)->assertOk()->assertSee('Return rate');
        Livewire::test(\App\Filament\Widgets\SalesChart::class)->assertOk();
        Livewire::test(\App\Filament\Widgets\SourceChart::class)->assertOk();
        Livewire::test(\App\Filament\Widgets\LowStockProducts::class)->assertOk()->assertCanSeeTableRecords([$p]);
    }

    public function test_csv_export_neutralises_formula_injection(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", \App\Services\Report\OrderCsvExporter::safe('=HYPERLINK("x")'));
        $this->assertSame('01711000222', \App\Services\Report\OrderCsvExporter::safe('01711000222'));
    }
}
