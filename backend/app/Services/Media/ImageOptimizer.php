<?php

namespace App\Services\Media;

use Filament\Forms\Components\BaseFileUpload;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * আপলোড করা JPG/PNG ছবি ছোট করে (সর্বোচ্চ ১৬০০px) WebP-তে সেভ করে — পেজ দ্রুত লোড হয়।
 * GD-তে WebP না থাকলে, ছবি মেমরিতে না ধরলে বা কোনো সমস্যা হলে আসল ফাইলটাই থাকে (null ফেরত)।
 */
class ImageOptimizer
{
    public const MAX_WIDTH = 1600;
    public const QUALITY = 82;

    public static function supported(): bool
    {
        return function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
    }

    /**
     * এই আপলোড ঘরের ছবি কি WebP হবে? শুধু ছবির ঘর; যেখানে PDF-ও দেয়া যায় (NID, CV, কাজের ফাইল) সেখানে আসল কাগজটাই থাকে।
     * লোগো/favicon আর শেয়ারের ছবি যেমন দেয়া তেমন: Outlook, পুরনো ব্রাউজার আর কিছু মেসেজিং অ্যাপ WebP দেখায় না।
     */
    public static function wants(BaseFileUpload $field): bool
    {
        $types = $field->getAcceptedFileTypes() ?? [];

        return $types !== [] && collect($types)->every(fn ($t) => str_starts_with((string) $t, 'image/'))
            && $field->getName() !== 'og_image' && trim((string) $field->getDirectory(), '/') !== 'branding';
    }

    /** আপলোড ঘর থেকে সরাসরি (AppServiceProvider); null = Filament-এর সাধারণ সেভ */
    public function storeUpload(BaseFileUpload $field, TemporaryUploadedFile $file): ?string
    {
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png'], true) || ! self::wants($field)) {
            return null;
        }

        return $this->storeAsWebp($file->get(), $mime, $field->getDiskName(), $field->getDirectory(), $field->getVisibility());
    }

    /** @return string|null সেভ করা পাথ, অথবা null (তখন সাধারণভাবে সেভ করতে হবে) */
    public function storeAsWebp(string $contents, string $mime, string $disk, ?string $directory, string $visibility = 'public'): ?string
    {
        $webp = $this->encode($contents, $mime);
        if ($webp === null) {
            return null;
        }
        try {
            $path = trim(($directory ? $directory.'/' : '').Str::ulid().'.webp', '/');

            return Storage::disk($disk)->put($path, $webp, $visibility) ? $path : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Facebook ফিড, শেয়ারের ছবি আর Google-এর জন্য: `media:webp` যে ছবি বদলেছে (x.jpg.webp) তার আসল JPG/PNG।
     * সেগুলোর পুরনো লিংক একই থাকে, আর যে অ্যাপ WebP নেয় না সেও ছবি পায়।
     */
    public static function shareable(string $path): string
    {
        $orig = preg_replace('/(\.(?:jpe?g|png))\.webp$/i', '$1', $path);

        return $orig !== $path && Storage::disk('public')->exists($orig) ? $orig : $path;
    }

    /** ছোট করা, সোজা করা WebP-র বাইট; না পারলে null */
    public function encode(string $contents, string $mime): ?string
    {
        if (! in_array($mime, ['image/jpeg', 'image/png'], true) || ! self::supported()) {
            return null;
        }

        try {
            [$w, $h] = @getimagesizefromstring($contents) ?: [0, 0];
            $turn = $mime === 'image/jpeg' ? self::orientation($contents) : 1;
            if (! $w || ! $h || ! self::fits($w, $h)) {
                return null;
            }
            $src = @imagecreatefromstring($contents);
            if (! $src) {
                return null;
            }

            // ফোন কাত করে তোলা ছবি: চওড়ার সীমা ঘোরানোর পরের মাপে, তাই ৫–৮ হলে উচ্চতাটাই আসল চওড়া
            $shown = $turn >= 5 ? $h : $w;
            if ($shown > self::MAX_WIDTH) {
                $nw = max(1, (int) round($w * self::MAX_WIDTH / $shown));
                $nh = max(1, (int) round($h * self::MAX_WIDTH / $shown));
                $dst = imagecreatetruecolor($nw, $nh);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagedestroy($src);
                $src = $dst;
            } elseif (! imageistruecolor($src)) {
                imagepalettetotruecolor($src); // PNG-8 → WebP-র জন্য truecolor লাগে
            }
            $src = self::upright($src, $turn);
            imagesavealpha($src, true);

            ob_start();
            $ok = imagewebp($src, null, self::QUALITY);
            $webp = ob_get_clean();
            imagedestroy($src);

            return $ok && $webp ? $webp : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * ফোনের JPEG-এ লেখা "কতটা ঘোরাতে হবে" (EXIF Orientation, ১–৮)। WebP-তে এটা থাকে না, তাই ছবিটাই ঘোরাতে হয়।
     * নিজে পড়ে: exif এক্সটেনশন সব হোস্টিংয়ে থাকে না।
     */
    private static function orientation(string $jpeg): int
    {
        $at = strpos(substr($jpeg, 0, 65536), "Exif\0\0");
        if ($at === false) {
            return 1;
        }
        $tiff = substr($jpeg, $at + 6, 65536);
        [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $num = fn (string $f, int $pos, int $len) => strlen($tiff) >= $pos + $len ? unpack($f, $tiff, $pos)[1] : 0;
        $ifd = $num($long, 4, 4);
        for ($i = 0, $n = min(200, $num($short, $ifd, 2)); $i < $n; $i++) {
            $e = $ifd + 2 + $i * 12;
            if ($num($short, $e, 2) === 0x0112) {
                $o = $num($short, $e + 8, 2);

                return $o >= 1 && $o <= 8 ? $o : 1;
            }
        }

        return 1;
    }

    private static function upright(\GdImage $img, int $turn): \GdImage
    {
        // imagerotate ঘড়ির উল্টো দিকে ঘোরায়
        $angle = [3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$turn] ?? 0;
        if ($angle) {
            $img = imagerotate($img, $angle, 0) ?: $img;
        }
        if (in_array($turn, [2, 4, 5, 7], true)) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
        }

        return $img;
    }

    /**
     * ছবি খুলতে প্রতি পিক্সেলে ~৫ বাইট লাগে। মেমরি ছাড়িয়ে গেলে PHP মাঝপথে থেমে আপলোডটাই হারাতো।
     * ১২ মেগাপিক্সেলের ফোনের ছবি 128M-এ ধরে না, তাই দরকার হলে এই রিকোয়েস্টে 512M চাওয়া হয় (হোস্টিং না দিলে আসল ফাইল থাকে)।
     */
    private static function fits(int $w, int $h): bool
    {
        $small = min(1, self::MAX_WIDTH / min($w, $h));
        $need = memory_get_usage(true) + $w * $h * 5 + (int) ($w * $small * $h * $small * 10) + 16 * 1048576;
        $room = fn () => ($limit = ini_parse_quantity((string) ini_get('memory_limit'))) <= 0 || $need < $limit;
        if ($room()) {
            return true;
        }
        if ($need < 512 * 1048576) {
            @ini_set('memory_limit', '512M');
        }

        return $room();
    }
}
