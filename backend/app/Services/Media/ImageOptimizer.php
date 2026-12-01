<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * আপলোড করা JPG/PNG ছবি ছোট করে (সর্বোচ্চ ১৬০০px) WebP-তে সেভ করে — পেজ দ্রুত লোড হয়।
 * GD-তে WebP না থাকলে বা কোনো সমস্যা হলে আসল ফাইলটাই থাকে (null ফেরত)।
 */
class ImageOptimizer
{
    public const MAX_WIDTH = 1600;
    public const QUALITY = 82;

    public static function supported(): bool
    {
        return function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
    }

    /** @return string|null সেভ করা পাথ, অথবা null (তখন সাধারণভাবে সেভ করতে হবে) */
    public function storeAsWebp(string $contents, string $mime, string $disk, ?string $directory, string $visibility = 'public'): ?string
    {
        if (! in_array($mime, ['image/jpeg', 'image/png'], true) || ! self::supported()) {
            return null;
        }

        try {
            $src = @imagecreatefromstring($contents);
            if (! $src) {
                return null;
            }
            $w = imagesx($src);
            $h = imagesy($src);
            if ($w > self::MAX_WIDTH) {
                $nh = (int) round($h * self::MAX_WIDTH / $w);
                $dst = imagecreatetruecolor(self::MAX_WIDTH, $nh);
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, self::MAX_WIDTH, $nh, $w, $h);
                imagedestroy($src);
                $src = $dst;
            } elseif (! imageistruecolor($src)) {
                imagepalettetotruecolor($src); // PNG-8 → WebP-র জন্য truecolor লাগে
            }
            imagesavealpha($src, true);

            ob_start();
            $ok = imagewebp($src, null, self::QUALITY);
            $webp = ob_get_clean();
            imagedestroy($src);
            if (! $ok || ! $webp) {
                return null;
            }

            $path = trim(($directory ? $directory.'/' : '').Str::ulid().'.webp', '/');
            Storage::disk($disk)->put($path, $webp, $visibility);

            return $path;
        } catch (Throwable) {
            return null;
        }
    }
}
