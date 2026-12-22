<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Services\Seo\MetaInjector;
use App\Services\Settings\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SEO অডিটের ফিক্স (2026-12-09): সার্ভারের লেখা, 404, noindex, schema, sitemap, llms.txt, এক ঠিকানা */
class SeoAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function storefrontBuilt(): void
    {
        if (! is_file(public_path('app/index.html'))) {
            $this->markTestSkipped('storefront build missing');
        }
    }

    private function product(): Product
    {
        $cat = Category::create(['name' => ['en' => 'Rain Gear'], 'slug' => 'rain-gear', 'is_active' => true]);

        return Product::factory()->create([
            'category_id' => $cat->id, 'name' => ['en' => 'Rider Rain Suit'], 'slug' => 'rider-rain-suit',
            'short_description' => ['en' => 'Waterproof jacket and pant set.'], 'price' => 1500, 'sale_price' => 1200,
        ]);
    }

    public function test_server_html_has_heading_text_and_links_for_crawlers(): void
    {
        $this->storefrontBuilt();
        $p = $this->product();

        $html = $this->get('/product/'.$p->slug)->assertOk()->getContent();
        $this->assertStringContainsString('<div id="root"><div class="seo-snapshot', $html);
        $this->assertStringContainsString('<h1>Rider Rain Suit</h1>', $html);
        $this->assertStringContainsString('৳1,200', $html);
        $this->assertStringContainsString('href="/category/rain-gear"', $html);

        $cat = $this->get('/category/rain-gear')->assertOk()->getContent();
        $this->assertStringContainsString('href="/product/rider-rain-suit"', $cat);
        $this->get('/bn/category/rain-gear')->assertRedirect('/category/rain-gear')->assertStatus(301); // পুরোনো বাংলা লিংক

        // ব্যক্তিগত পেজে কোনো স্ন্যাপশট নয়
        $this->assertStringContainsString('<div id="root"></div>', $this->get('/cart')->getContent());
    }

    public function test_unknown_urls_return_404_and_private_pages_are_noindex(): void
    {
        $this->storefrontBuilt();
        $this->get('/no-such-page')->assertNotFound()->assertSee('noindex, follow', false);
        $this->get('/product/missing-slug')->assertNotFound();
        $this->get('/category/missing-slug')->assertNotFound();
        $this->get('/page/missing-slug')->assertNotFound();
        $this->get('/cart')->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get('/track-order')->assertOk()->assertSee('noindex, follow', false);
        $this->get('/products')->assertOk()->assertDontSee('name="robots"', false);

        $this->get('/en/products?sort=price')->assertRedirect('/products?sort=price')->assertStatus(301);
        $this->get('/en')->assertStatus(301);
    }

    public function test_titles_descriptions_and_schema(): void
    {
        $p = $this->product();
        $inj = app(MetaInjector::class);

        $m = $inj->resolve('product/'.$p->slug);
        $this->assertSame('Rider Rain Suit | '.\App\Support\Brand::name(), $m['title']);
        $types = array_column($m['jsonld'], '@type');
        $this->assertSame(['Product', 'BreadcrumbList'], $types);
        $this->assertArrayNotHasKey('brand', $m['jsonld'][0]); // আসল ব্র্যান্ড না থাকলে দোকানের নাম ব্র্যান্ড নয়
        $this->assertSame('1200.00', $m['jsonld'][0]['offers']['price']);
        $this->assertSame('MerchantReturnPolicy', $m['jsonld'][0]['offers']['hasMerchantReturnPolicy']['@type']);

        // লম্বা নাম: দোকানের নাম বাদ; বিবরণ ১৫৫-এর মধ্যে, শব্দ না কেটে
        $long = str_repeat('Very long product name ', 4);
        $this->assertLessThanOrEqual(155, mb_strlen(MetaInjector::describe(str_repeat('word ', 80))));
        $p->update(['seo_title' => ['en' => trim($long)]]);
        $this->assertSame(trim($long), $inj->resolve('product/'.$p->slug)['title']);

        $this->assertSame(['CollectionPage', 'BreadcrumbList'], array_column($inj->resolve('products')['jsonld'], '@type'));
        app(SettingsRepository::class)->set('general.phone', '01560015287');
        $home = $inj->resolve('/');
        $this->assertSame(['OnlineStore', 'WebSite'], array_column($home['jsonld'], '@type'));
        $this->assertSame('+8801560015287', $home['jsonld'][0]['telephone']);

        // রিটার্ন পলিসি: দিন সেটিং থেকে
        app(SettingsRepository::class)->set('general.returns_window', '2');
        $policy = $inj->resolve('/')['jsonld'][0]['hasMerchantReturnPolicy'];
        $this->assertSame('MerchantReturnPolicy', $policy['@type']);
        $this->assertSame(2, $policy['merchantReturnDays']);
        $this->assertSame('https://schema.org/MerchantReturnFiniteReturnWindow', $policy['returnPolicyCategory']);

        app(SettingsRepository::class)->set('seo.home_title_en', 'English home title');
        $this->assertSame('English home title', $inj->resolve('bn')['title']); // English only (v1.39.0)
        $this->assertSame('English home title', $this->getJson('/api/home?lang=bn')->json('title'));
    }

    public function test_sitemap_llms_and_robots(): void
    {
        $this->product();
        Page::create(['slug' => 'about', 'title' => ['en' => 'About Us'], 'content' => ['en' => 'Hello'], 'is_active' => true]);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringNotContainsString('/track-order', $xml);
        $this->assertStringContainsString('hreflang="x-default"', $xml);
        $this->assertStringContainsString('/product/rider-rain-suit</loc>', $xml);

        $llms = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')->getContent();
        $this->assertStringContainsString('# '.\App\Support\Brand::name(), $llms);
        $this->assertStringContainsString('[Rider Rain Suit](', $llms);
        $this->assertStringContainsString('1,200 BDT', $llms);
        $this->assertStringContainsString('[About Us](', $llms);

        $this->get('/robots.txt')->assertSee('Disallow: /lp/')->assertDontSee('/bn/');
    }

    public function test_www_and_http_redirect_to_canonical_host_in_production(): void
    {
        config(['app.url' => 'https://shop.example']);
        $this->app['env'] = 'production';

        $this->get('https://www.shop.example/products?x=1')->assertRedirect('https://shop.example/products?x=1')->assertStatus(301);
        $this->get('http://shop.example/robots.txt')->assertRedirect('https://shop.example/robots.txt');
        $this->get('https://shop.example/robots.txt')->assertOk();
        // অন্য হোস্ট বা POST — কিছুই নয়
        $this->get('https://other.example/robots.txt')->assertOk();
    }
}
