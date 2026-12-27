<?php

namespace Tests\Feature;

use App\Filament\Resources\BrandResource\Pages\CreateBrand;
use App\Models\Brand;
use App\Models\User;
use App\Services\Media\ImageOptimizer;
use Database\Seeders\RolesSeeder;
use Filament\Forms\Components\FileUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** অ্যাডমিনে দেয়া JPG/PNG সত্যিই ছোট হয়ে WebP হয় (v1.53.0; আগে কোডটা ছিল কিন্তু চলত না) */
class ImageUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (! ImageOptimizer::supported()) {
            $this->markTestSkipped('GD WebP not available');
        }
        Storage::fake('public');
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_active' => true]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
    }

    /** বাঁ দিক লাল, ডান দিক নীল; $turn দিলে EXIF Orientation সহ */
    private function jpeg(int $w, int $h, ?int $turn = null): string
    {
        $i = imagecreatetruecolor($w, $h);
        imagefilledrectangle($i, 0, 0, intdiv($w, 2), $h, imagecolorallocate($i, 220, 20, 20));
        imagefilledrectangle($i, intdiv($w, 2), 0, $w, $h, imagecolorallocate($i, 20, 20, 220));
        ob_start();
        imagejpeg($i, null, 95);
        $j = ob_get_clean();
        if ($turn !== null) {
            // জোড় হলে little-endian (বেশিরভাগ Android), বিজোড় হলে big-endian (iPhone); Orientation দ্বিতীয় ঘরে
            $tiff = $turn % 2 === 0
                ? "II*\0".pack('V', 8).pack('v', 2).pack('vvVvv', 0x0100, 3, 1, $w, 0).pack('vvVvv', 0x0112, 3, 1, $turn, 0).pack('V', 0)
                : "MM\0*".pack('N', 8).pack('n', 2).pack('nnNnn', 0x0100, 3, 1, $w, 0).pack('nnNnn', 0x0112, 3, 1, $turn, 0).pack('N', 0);
            $j = "\xFF\xD8\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\0\0".$tiff.substr($j, 2);
        }

        return $j;
    }

    private function colorAt(string $path, float $x, float $y): string
    {
        $i = imagecreatefromstring(Storage::disk('public')->get($path));
        $c = imagecolorsforindex($i, imagecolorat($i, (int) (imagesx($i) * $x), (int) (imagesy($i) * $y)));

        return $c['red'] > $c['blue'] ? 'red' : 'blue';
    }

    public function test_photo_from_an_admin_form_becomes_a_small_webp(): void
    {
        Livewire::test(CreateBrand::class)->fillForm([
            'name' => 'Photo Brand', 'logo' => [UploadedFile::fake()->createWithContent('big.jpg', $this->jpeg(2400, 1200))],
        ])->call('create')->assertHasNoFormErrors();

        $path = Brand::where('name', 'Photo Brand')->firstOrFail()->logo;
        $this->assertMatchesRegularExpression('#^brands/[0-9A-Z]{26}\.webp$#', $path);
        [$w, $h, $type] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([1600, 800, IMAGETYPE_WEBP], [$w, $h, $type]);
        $this->assertCount(1, Storage::disk('public')->files('brands'));
    }

    public function test_gif_is_saved_as_it_is(): void
    {
        $i = imagecreate(10, 10);
        imagecolorallocate($i, 1, 2, 3);
        ob_start();
        imagegif($i);
        $gif = ob_get_clean();
        Livewire::test(CreateBrand::class)->fillForm([
            'name' => 'Gif Brand', 'logo' => [UploadedFile::fake()->createWithContent('a.gif', $gif)],
        ])->call('create')->assertHasNoFormErrors();
        $this->assertStringEndsWith('.gif', Brand::where('name', 'Gif Brand')->firstOrFail()->logo);
    }

    public function test_only_photo_fields_change(): void
    {
        $wants = fn (FileUpload $f) => ImageOptimizer::wants($f);
        $this->assertTrue($wants(FileUpload::make('image')->image()->directory('banners')));
        $this->assertTrue($wants(FileUpload::make('photo')->image()->disk('local')->directory(fn () => 'prescriptions/2027-01')));
        // লোগো, favicon, শেয়ারের ছবি আর কাগজপত্র আসলটাই থাকে
        $this->assertFalse($wants(FileUpload::make('favicon')->image()->directory('branding')));
        $this->assertFalse($wants(FileUpload::make('og_image')->image()->directory('products/og')));
        $this->assertFalse($wants(FileUpload::make('documents')->acceptedFileTypes(['image/*', 'application/pdf'])->directory('employees/docs')));
        $this->assertFalse($wants(FileUpload::make('file')->directory('imports')));
    }

    /** ফোনের ছবি কাত হয়ে যায় না */
    public function test_phone_photo_is_turned_upright(): void
    {
        $o = app(ImageOptimizer::class);
        // [EXIF, লাল কোন দিকে থাকবে]
        foreach ([1 => [.1, .5], 2 => [.9, .5], 3 => [.9, .5], 4 => [.1, .5], 5 => [.5, .1], 6 => [.5, .1], 7 => [.5, .9], 8 => [.5, .9]] as $turn => [$x, $y]) {
            $path = $o->storeAsWebp($this->jpeg(400, 200, $turn), 'image/jpeg', 'public', 't');
            [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
            $this->assertSame($turn >= 5 ? [200, 400] : [400, 200], [$w, $h], "size for $turn");
            $this->assertSame('red', $this->colorAt($path, $x, $y), "red side for $turn");
            $this->assertSame('blue', $this->colorAt($path, 1 - $x, 1 - $y), "blue side for $turn");
        }
        // কাত করে তোলা বড় ছবি: ঘোরানোর পরের চওড়া ১৬০০
        $path = $o->storeAsWebp($this->jpeg(3000, 2000, 6), 'image/jpeg', 'public', 't');
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([1600, 2400], [$w, $h]);
    }

    public function test_picture_too_big_for_memory_or_broken_keeps_the_original(): void
    {
        $o = app(ImageOptimizer::class);
        $this->assertNull($o->storeAsWebp("\xFF\xD8\xFFnot a photo", 'image/jpeg', 'public', 't'));
        // ৩০০০০×৩০০০০ লেখা ছোট একটা PNG: খুলতে গেলে মেমরি শেষ হয়ে যেত
        $ihdr = 'IHDR'.pack('NNCCCCC', 30000, 30000, 8, 2, 0, 0, 0);
        $old = ini_set('memory_limit', '512M');
        $this->assertNull($o->storeAsWebp("\x89PNG\r\n\x1a\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr)), 'image/png', 'public', 't'));
        ini_set('memory_limit', $old);
        $this->assertSame([], Storage::disk('public')->files('t'));

        // কম মেমরির হোস্টিংয়েও ফোনের ১২ মেগাপিক্সেল ছবি ছোট হয়
        $photo = $this->jpeg(4000, 3000, 6);
        ini_set('memory_limit', (int) ceil(memory_get_usage(true) / 1048576 + 80).'M');
        $path = $o->storeAsWebp($photo, 'image/jpeg', 'public', 't');
        ini_set('memory_limit', $old);
        $this->assertNotNull($path);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([1600, 2133], [$w, $h]);
    }
}
