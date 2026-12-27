<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Services\Media\SmallImage;
use App\Services\Theme\ThemeColors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** PageSpeed (v1.55.1): HTML-এর সাথে তথ্য, আগে নামানোর ট্যাগ, ছোট ছবি, কম্প্রেস, রঙের কনট্রাস্ট */
class StorefrontSpeedTest extends TestCase
{
    use RefreshDatabase;

    private function built(): void
    {
        if (! is_file(public_path('app/manifest.json'))) {
            $this->markTestSkipped('storefront build missing');
        }
    }

    private function png(int $w, int $h): string
    {
        $i = imagecreatetruecolor($w, $h);
        for ($k = 0; $k < 400; $k++) {
            imagefilledellipse($i, random_int(0, $w), random_int(0, $h), 60, 60, imagecolorallocate($i, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        ob_start();
        imagepng($i);

        return (string) ob_get_clean();
    }

    private function pageData(string $html): array
    {
        $this->assertSame(1, preg_match('#<script>window\.__DATA__=(.*?)</script>#s', $html, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_home_html_carries_the_same_data_as_the_api_and_preloads(): void
    {
        $this->built();
        Storage::fake('public');
        Storage::disk('public')->put('banners/a.png', $this->png(1600, 504));
        Banner::create(['position' => Banner::POSITION_HERO, 'title' => ['en' => ''], 'image' => 'banners/a.png', 'is_active' => true]);
        $cat = Category::create(['name' => ['en' => 'Rain </script><b>'], 'slug' => 'rain', 'is_active' => true]);
        Product::factory()->create(['category_id' => $cat->id, 'is_featured' => true, 'name' => ['en' => 'Suit </script><script>alert(1)</script>']]);

        $html = $this->get('/')->assertOk()->getContent();
        $data = $this->pageData($html);
        $this->assertEquals($this->getJson('/api/home?lang=en')->json(), $data['home']);
        $this->assertEquals($this->getJson('/api/bootstrap?lang=en')->json(), $data['bootstrap']);
        $this->assertStringNotContainsString('<script>alert(1)', $html);

        $sm = $data['home']['hero'][0]['image_sm'];
        $this->assertStringContainsString('/thumbs/w800/banners/a.png.webp', $sm);
        $this->assertStringContainsString('rel="preload" as="image" fetchpriority="high"', $html);
        $this->assertStringContainsString('imagesrcset="'.$sm.' 800w, ', $html);

        $manifest = json_decode((string) file_get_contents(public_path('app/manifest.json')), true);
        foreach (['src/pages/HomePage.tsx', 'src/components/StoreLayout.tsx'] as $k) {
            $this->assertStringContainsString('<link rel="modulepreload" crossorigin href="/app/'.$manifest[$k]['file'].'">', $html);
        }
        $this->assertSame(2, substr_count($html, 'rel="preload" as="font"'));
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        // CSS HTML-এর ভেতরে, আর থিমের রং তার পরে (নইলে দোকানের রং বসত না)
        $this->assertStringNotContainsString('rel="stylesheet"', $html);
        $css = strpos($html, '<style data-app>');
        $this->assertNotFalse($css);
        $theme = app(\App\Services\Theme\ThemeColors::class)->styleTag();
        if ($theme !== '') {
            $this->assertGreaterThan($css, strpos($html, $theme));
        }
    }

    public function test_other_pages_get_only_what_they_need(): void
    {
        $this->built();
        $p = Product::factory()->create();
        $manifest = json_decode((string) file_get_contents(public_path('app/manifest.json')), true);

        $html = $this->get('/product/'.$p->slug)->assertOk()->getContent();
        $this->assertSame(['bootstrap'], array_keys($this->pageData($html)));
        $this->assertStringContainsString($manifest['src/pages/ProductPage.tsx']['file'], $html);
        $this->assertStringNotContainsString($manifest['src/pages/HomePage.tsx']['file'], $html);

        // ল্যান্ডিং পেজ আলাদা: স্টোরের খোলস বা তথ্য যায় না
        $lp = $this->get('/lp/none')->getContent();
        $this->assertStringNotContainsString('__DATA__', $lp);
        $this->assertStringContainsString($manifest['src/pages/LandingPage.tsx']['file'], $lp);
        $this->assertStringNotContainsString($manifest['src/components/StoreLayout.tsx']['file'], $lp);
    }

    public function test_small_picture_copies(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $disk->put('products/big.png', $this->png(1000, 1000));
        $disk->put('products/tiny.png', $this->png(200, 200));
        $s = app(SmallImage::class);

        $url = $s->url('products/big.png', SmallImage::CARD);
        $this->assertStringEndsWith('/thumbs/w480/products/big.png.webp', $url);
        [$w, $h, $type] = getimagesize($disk->path('thumbs/w480/products/big.png.webp'));
        $this->assertSame([480, 480, IMAGETYPE_WEBP], [$w, $h, $type]);
        $this->assertTrue($disk->exists('products/big.png'));

        // ছোট ছবি, বাইরের লিংক, নেই এমন ফাইল আর ভুল পথ: আসলটাই চলবে
        $this->assertNull($s->url('products/tiny.png', SmallImage::CARD));
        foreach ([null, '', 'https://x.test/a.png', '/images/a.png', '../.env', 'products/../../x.png', 'products/none.png', 'a.svg'] as $bad) {
            $this->assertNull($s->url($bad, SmallImage::CARD));
        }

        // আসল ছবি বদলালে কপিও নতুন হয়
        $disk->put('products/big.png', $this->png(1000, 500));
        touch($disk->path('products/big.png'), time() + 60);
        clearstatcache();
        $s->url('products/big.png', SmallImage::CARD);
        $this->assertSame(240, getimagesize($disk->path('thumbs/w480/products/big.png.webp'))[1]);
    }

    public function test_one_request_makes_only_a_few_copies(): void
    {
        Storage::fake('public');
        $png = $this->png(900, 900);
        foreach (range(1, 9) as $i) {
            Storage::disk('public')->put("p/$i.png", $png);
        }
        $s = app(SmallImage::class);
        $this->assertSame($s, app(SmallImage::class));
        $made = collect(range(1, 9))->filter(fn ($i) => $s->url("p/$i.png", SmallImage::CARD))->count();
        $this->assertSame(6, $made);
    }

    public function test_badge_colour_is_readable_and_logo_size_is_sent(): void
    {
        $t = app(\App\Services\Theme\ThemeColors::class);
        $this->assertGreaterThanOrEqual(4.5, $t::contrast($t::defaults()['sale'], '#ffffff'));
        $t->save(['sale' => '#ff8800']);
        $this->assertGreaterThanOrEqual(4.5, $t::contrast($t->variables()['sale'], '#ffffff'));
        $this->assertSame('#ff8800', $t->all()['sale']);

        $this->assertNull(\App\Support\Brand::forApi()['logo_size']);
        Storage::fake('public');
        Storage::disk('public')->put('branding/l.png', $this->png(400, 90));
        app(\App\Services\Settings\SettingsRepository::class)->set(\App\Support\Brand::LOGO, 'branding/l.png');
        $this->assertSame([400, 90], \App\Support\Brand::forApi()['logo_size']);
    }

    public function test_home_queries_do_not_grow_with_products(): void
    {
        \App\Support\Modules::save(['branches' => true, 'inventory' => true]);
        $cat = Category::create(['name' => ['en' => 'A'], 'slug' => 'a', 'is_active' => true]);
        $count = function () {
            $n = 0;
            \DB::listen(function () use (&$n) { $n++; });
            $this->getJson('/api/home?lang=en')->assertOk();

            return $n;
        };
        Product::factory()->count(2)->create(['category_id' => $cat->id, 'is_featured' => true]);
        $this->getJson('/api/home?lang=en')->assertOk(); // প্রথমবার ক্যাশ ভরে
        $few = $count();
        Product::factory()->count(7)->create(['category_id' => $cat->id, 'is_featured' => true]);
        $this->assertTrue(\App\Support\Branches::enabled());
        $this->assertLessThanOrEqual($few + 1, $count());
    }

    public function test_javascript_is_compressed_and_muted_text_is_readable(): void
    {
        $this->assertStringContainsString('text/javascript', (string) file_get_contents(public_path('.htaccess')));
        foreach (['#2a1a22', '#111827', '#333333'] as $ink) {
            app(ThemeColors::class)->save(['ink' => $ink]);
            $v = app(ThemeColors::class)->variables()['muted-2'] ?? null;
            if ($v) {
                $this->assertGreaterThanOrEqual(4.5, ThemeColors::contrast($v, '#ffffff'));
            }
        }
    }
}
