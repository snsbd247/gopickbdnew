<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Media\ImageOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** ফেজ ৮: নিরাপত্তা হেডার, session API, ছবি WebP, ব্যাকআপ, লাইভ চেক */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_on_web_and_api(): void
    {
        foreach (['/robots.txt', '/api/bootstrap'] as $url) {
            $this->get($url)->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
    }

    public function test_session_endpoint_returns_null_for_guests_and_user_when_logged_in(): void
    {
        $this->getJson('/api/session')->assertOk()->assertExactJson(['user' => null]);

        $u = User::factory()->create(['phone' => '01711000999']);
        $this->actingAs($u, 'web')->getJson('/api/session')->assertOk()
            ->assertJsonPath('user.id', $u->id)->assertJsonPath('user.phone', '01711000999');
    }

    public function test_png_upload_is_resized_and_converted_to_webp(): void
    {
        if (! ImageOptimizer::supported()) {
            $this->markTestSkipped('GD WebP not available');
        }
        Storage::fake('public');
        $img = imagecreatetruecolor(2400, 1200);
        imagefill($img, 0, 0, imagecolorallocate($img, 143, 34, 82));
        ob_start();
        imagepng($img);
        $png = ob_get_clean();

        $path = app(ImageOptimizer::class)->storeAsWebp($png, 'image/png', 'public', 'products');

        $this->assertStringStartsWith('products/', $path);
        $this->assertStringEndsWith('.webp', $path);
        [$w, $h, $type] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([1600, 800, IMAGETYPE_WEBP], [$w, $h, $type]);

        // GIF বা অন্য ফরম্যাট বদলায় না
        $this->assertNull(app(ImageOptimizer::class)->storeAsWebp('GIF89a', 'image/gif', 'public', 'x'));
    }

    public function test_backup_dumps_without_password_in_arguments_and_prunes(): void
    {
        config(['database.connections.mysql.password' => 'S3cret!', 'backup.mail_to' => null]);
        $dir = storage_path('app/backups');
        @mkdir($dir, 0777, true);
        // মেয়াদ পার হলেও শেষ ৩টা থাকে (ব্যাকআপ বন্ধ হয়ে গেলে যেন সব না মুছে যায়); তার আগেরটা মোছে
        touch($old = $dir.'/db-'.now()->subDays(40)->format('Y-m-d').'_020000.sql.gz', now()->subDays(40)->getTimestamp());
        $last = [];
        foreach ([1, 2, 3] as $i) {
            touch($last[] = $dir.'/db-'.now()->subDays(30 + $i)->format('Y-m-d').'_020000.sql.gz', now()->subDays(30 + $i)->getTimestamp());
        }

        Process::fake(function ($process) {
            $arg = collect((array) $process->command)->first(fn ($a) => str_starts_with($a, '--result-file='));
            file_put_contents(substr($arg, strlen('--result-file=')), "CREATE TABLE x (id int);\n");

            return Process::result('');
        });

        $this->artisan('backup:run')->assertSuccessful();

        Process::assertRan(fn ($p) => ! str_contains(implode(' ', (array) $p->command), 'S3cret!')
            && ($p->environment['MYSQL_PWD'] ?? null) === 'S3cret!');
        $this->assertFileDoesNotExist($old);
        foreach ($last as $f) {
            $this->assertFileExists($f);
            unlink($f);
        }
        $files = glob($dir.'/db-*.sql.gz');
        $this->assertCount(1, $files);
        $this->assertStringContainsString('CREATE TABLE', gzdecode(file_get_contents($files[0])));
        array_map('unlink', $files);
    }

    public function test_rich_text_is_sanitized_before_reaching_the_storefront(): void
    {
        $p = \App\Models\Product::factory()->create(['description' => [
            'en' => '<p onclick="steal()">Soft <strong>cotton</strong><script>alert(1)</script> <a href="javascript:alert(2)">x</a> <a href="https://nokshirong.com">ok</a></p>',
            'bn' => '<p>নরম <em>কাপড়</em></p>',
        ]]);

        $html = $this->getJson('/api/products/'.$p->slug)->assertOk()->json('data.description');
        $this->assertStringContainsString('<strong>cotton</strong>', $html);
        $this->assertStringContainsString('href="https://nokshirong.com"', $html);
        foreach (['<script', 'onclick', 'javascript:', 'alert(1)'] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }
        // English only (v1.39.0): ?lang=bn আর কাজ করে না
        $this->assertStringContainsString('<strong>cotton</strong>', $this->getJson('/api/products/'.$p->slug.'?lang=bn')->json('data.description'));
    }

    public function test_live_check_reports_failures_in_production_mode(): void
    {
        config(['app.env' => 'production', 'app.debug' => true]);
        $this->app['env'] = 'production';
        Process::fake();

        $this->artisan('app:live-check')
            ->expectsOutputToContain('APP_DEBUG')
            ->assertFailed();
    }
}
