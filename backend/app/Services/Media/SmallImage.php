<?php

namespace App\Services\Media;

use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * ওয়েবসাইটের কার্ড, ব্যানার আর লোগোর ছোট WebP কপি (PageSpeed, v1.55.1)।
 *
 * ফোনে ১৯০px-এর কার্ডে ৮০০–১৬০০px-এর আসল ছবি নামত। কপি থাকে public ডিস্কের `thumbs/`-এ, প্রথম দরকারে তৈরি হয়;
 * এক রিকোয়েস্টে কয়েকটাই, যাতে কোনো দর্শক অপেক্ষা না করে — বাকিগুলো পরের রিকোয়েস্টে, ততক্ষণ আসল ছবি দেখায়।
 * আসল ছবি বদলায় না; `thumbs/` মুছে দিলে আবার নিজে তৈরি হয়।
 */
#[Scoped] // এক রিকোয়েস্টে একটাই, নইলে PER_REQUEST-এর গোনা কাজ করে না
class SmallImage
{
    public const DIR = 'thumbs';
    public const CARD = 480;
    public const TILE = 320;
    public const BANNER = 800;
    public const BANNER_MID = 1200;
    public const LOGO_HEIGHT = 160;
    private const QUALITY = 78;
    /** এক রিকোয়েস্টে সর্বোচ্চ কতটা নতুন কপি */
    private const PER_REQUEST = 6;

    private int $made = 0;

    /** public ডিস্কের ছবি → ছোট কপির URL; কপি নেই, লাগে না বা বানানো যায়নি = null (তখন আসল ছবি) */
    public function url(?string $path, int $size, bool $byHeight = false): ?string
    {
        if (! $path || str_contains($path, '..') || preg_match('#^(https?:)?/#i', $path) || ! preg_match('/\.(jpe?g|png|webp)$/i', $path)) {
            return null;
        }
        try {
            $disk = Storage::disk('public');
            $rel = self::DIR.'/'.($byHeight ? 'h' : 'w').$size.'/'.$path.'.webp';
            $src = $disk->path($path);
            $dst = $disk->path($rel);
            $time = @filemtime($src);
            if (! $time) {
                return null;
            }
            if (is_file($dst) && filemtime($dst) >= $time) {
                return $disk->url($rel);
            }
            if (is_file($dst.'.no') && filemtime($dst.'.no') >= $time) {
                return null; // আগেই দেখা হয়েছে: ছোট করে লাভ নেই
            }
            if ($this->made >= self::PER_REQUEST || ! ImageOptimizer::supported()) {
                return null;
            }
            $this->made++;
            @mkdir(dirname($dst), 0755, true);
            $webp = $this->make($src, $size, $byHeight);
            // অর্ধেক লেখা ফাইল যেন কেউ না পায়: আগে আলাদা নামে, তারপর নাম বদল
            $tmp = $dst.'.'.bin2hex(random_bytes(4)).'.tmp';
            if (@file_put_contents($tmp, $webp ?? '') === false || ! @rename($tmp, $webp === null ? $dst.'.no' : $dst)) {
                @unlink($tmp);

                return null;
            }

            return $webp === null ? null : $disk->url($rel);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return string|null WebP; ছবি আগেই ছোট বা ১৫%-এর কম লাভ হলে null */
    private function make(string $file, int $size, bool $byHeight): ?string
    {
        [$w, $h] = @getimagesize($file) ?: [0, 0];
        $scale = $w && $h ? $size / ($byHeight ? $h : $w) : 1;
        if ($scale >= 1 || ! ImageOptimizer::fits($w, $h)) {
            return null;
        }
        $img = @imagecreatefromstring((string) file_get_contents($file));
        if (! $img) {
            return null;
        }
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        $ok = imagewebp($dst, null, self::QUALITY);
        $webp = (string) ob_get_clean();
        imagedestroy($img);
        imagedestroy($dst);

        return $ok && $webp !== '' && strlen($webp) < filesize($file) * 0.85 ? $webp : null;
    }
}
