<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\LandingPage;
use App\Models\Product;
use App\Services\Media\ImageOptimizer;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** পুরনো ছবি WebP করা: media:webp (v1.55.0) */
class MediaWebpTest extends TestCase
{
    use RefreshDatabase;

    private Product $p;

    private Category $c;

    private LandingPage $lp;

    protected function setUp(): void
    {
        parent::setUp();
        if (! ImageOptimizer::supported()) {
            $this->markTestSkipped('GD WebP not available');
        }
        Storage::fake('public');
        $d = Storage::disk('public');
        $d->put('products/a.jpg', $this->picture(100));
        $d->put('products/tight.jpg', $this->picture(5)); // আগেই খুব ছোট করা: WebP-তে লাভ নেই
        $d->put('products/broken.jpg', 'not a picture');
        $d->put('categories/c.png', $this->picture(null));
        $d->put('landing/hero.png', $this->picture(null));
        $d->put('landing/og/share.png', $this->picture(null));

        $this->c = Category::create(['name' => ['en' => 'Rain Gear'], 'slug' => 'rain-gear', 'is_active' => true, 'image' => 'categories/c.png']);
        $this->p = Product::factory()->create(['name' => ['en' => 'Rain coat'], 'slug' => 'rain-coat', 'category_id' => $this->c->id]);
        foreach (['products/a.jpg', 'products/tight.jpg', 'products/broken.jpg', 'products/gone.jpg', 'products/new.webp'] as $i => $path) {
            $this->p->images()->create(['path' => $path, 'sort' => $i]);
        }
        $this->lp = LandingPage::create(['product_id' => $this->p->id, 'title' => 'Rain coat', 'slug' => 'rain', 'status' => LandingPage::PUBLISHED, 'og_image' => 'landing/og/share.png',
            'sections' => [['type' => 'hero', 'data' => ['images' => ['landing/hero.png'], 'heading' => 'ছবি landing/hero.png দেখুন', 'other' => 'big-landing/hero.png']]]]);
    }

    /** ছবির মতো ওঠানামা করা রং; $q = JPEG মান, null = PNG */
    private function picture(?int $q): string
    {
        mt_srand(7);
        $i = imagecreatetruecolor(240, 180);
        for ($x = 0; $x < 240; $x++) {
            for ($y = 0; $y < 180; $y++) {
                imagesetpixel($i, $x, $y, imagecolorallocate($i, (int) (127 + 90 * sin($x / 17)) + mt_rand(0, 25), (int) (127 + 90 * cos($y / 13)) + mt_rand(0, 25), ($x + $y) % 256));
            }
        }
        ob_start();
        $q === null ? imagepng($i) : imagejpeg($i, null, $q);

        return (string) ob_get_clean();
    }

    /** @return array<int, string> */
    private function paths(): array
    {
        return DB::table('product_images')->orderBy('sort')->pluck('path')->all();
    }

    public function test_without_apply_nothing_changes(): void
    {
        $before = $this->paths();
        $files = Storage::disk('public')->allFiles();
        $this->artisan('media:webp')->expectsOutputToContain('7 pictures in use are JPG/PNG')->assertSuccessful();
        $this->assertSame($before, $this->paths());
        $this->assertSame($files, Storage::disk('public')->allFiles());
    }

    public function test_apply_converts_keeps_originals_and_undo_brings_them_back(): void
    {
        $d = Storage::disk('public');
        $before = $this->paths();
        $sections = $this->lp->fresh()->sections;
        $time = DB::table('products')->value('updated_at');

        $this->artisan('media:webp', ['--apply' => true])->expectsOutputToContain('Converted 3')->assertSuccessful();
        // লাভ নেই, নষ্ট, হারানো আর আগে থেকেই WebP: যেমন ছিল
        $this->assertSame(['products/a.jpg.webp', 'products/tight.jpg', 'products/broken.jpg', 'products/gone.jpg', 'products/new.webp'], $this->paths());
        $this->assertSame('image/webp', getimagesizefromstring($d->get('products/a.jpg.webp'))['mime']);
        $this->assertLessThan($d->size('products/a.jpg'), $d->size('products/a.jpg.webp'));
        $this->assertSame('categories/c.png.webp', $this->c->fresh()->image);
        $data = $this->lp->fresh()->sections[0]['data'];
        $this->assertSame(['landing/hero.png.webp'], $data['images']);
        $this->assertSame('ছবি landing/hero.png দেখুন', $data['heading']); // লেখার ভেতরে হাত পড়ে না
        $this->assertSame('big-landing/hero.png', $data['other']);
        $this->assertSame('landing/og/share.png', $this->lp->fresh()->og_image);
        $this->assertTrue($d->exists('products/a.jpg'));
        $this->assertSame($time, DB::table('products')->value('updated_at'));

        // আবার চালালে নতুন কিছু হয় না
        $this->artisan('media:webp', ['--apply' => true])->expectsOutputToContain('Converted 0')->assertSuccessful();

        $this->artisan('media:webp', ['--undo' => true])->expectsOutputToContain('3 pictures')->assertSuccessful();
        $this->assertSame($before, $this->paths());
        $this->assertSame($sections, $this->lp->fresh()->sections);
        $this->assertSame('categories/c.png', $this->c->fresh()->image);
    }

    public function test_facebook_and_google_keep_the_original_link(): void
    {
        $this->artisan('media:webp', ['--apply' => true])->assertSuccessful();
        $csv = $this->get('/feeds/facebook.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('products/a.jpg,', $csv);
        $this->assertStringNotContainsString('a.jpg.webp', $csv);
        $map = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('products/a.jpg<', $map);
        // আসলটা না থাকলে WebP-টাই যায়, ভাঙা লিংক নয়
        Storage::disk('public')->delete('products/a.jpg');
        $this->assertSame('products/a.jpg.webp', ImageOptimizer::shareable('products/a.jpg.webp'));
    }

    public function test_it_refuses_when_branch_computers_sync(): void
    {
        Modules::save(['branches' => true, 'offline_sync' => true]);
        $before = $this->paths();
        $this->artisan('media:webp', ['--apply' => true])->assertFailed();
        $this->assertSame($before, $this->paths());
    }
}
