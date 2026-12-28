<?php

namespace App\Http\Controllers;

use App\Services\Push\Push;
use App\Services\Settings\SettingsRepository;
use App\Services\Theme\ThemeColors;
use App\Support\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Customer app (PWA) — মডিউল customer_app, v1.31.0 (plan.md §১৪.জ-৯)।
 * manifest, service worker (রুট scope — পুরো সাইট), অ্যাপের আইকন, অফলাইন পাতা।
 * সব দোকানের সেটিং থেকে (নাম, লোগো, রং) — কোডে কোনো দোকানের কিছু নেই।
 */
class PwaController extends Controller
{
    public const SIZES = [192, 512];

    private function guard(): void
    {
        abort_unless(Push::on() && \App\Support\Modules::enabled('storefront'), 404);
    }

    public function manifest(SettingsRepository $settings): JsonResponse
    {
        $this->guard();
        $name = Brand::name();
        $colors = app(ThemeColors::class)->all();
        $v = $this->iconVersion();
        $icons = [];
        foreach (self::SIZES as $s) {
            $icons[] = ['src' => "/pwa-icon-{$s}.png?v={$v}", 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => 'any'];
            $icons[] = ['src' => "/pwa-icon-{$s}.png?v={$v}&m=1", 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => 'maskable'];
        }
        $tagline = trim((string) ($settings->get('general.tagline_en')));

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => mb_strlen($name) > 12 ? mb_substr($name, 0, 12) : $name,
            'description' => $tagline ?: $name,
            'start_url' => '/?source=app',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#ffffff',
            'theme_color' => $colors['brand'],
            'icons' => $icons,
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** লোগো বদলালে আইকনও নতুন হয় */
    private function iconVersion(): string
    {
        $s = Brand::settings();

        return substr(md5(Brand::name().'|'.$s->get(Brand::LOGO_ROUND).'|'.$s->get(Brand::LOGO).'|'.app(ThemeColors::class)->all()['brand']), 0, 8);
    }

    /** গোল লোগো (না থাকলে মূল লোগো) সাদা ক্যানভাসে মাঝখানে; লোগো না থাকলে ব্র্যান্ড রঙে নামের প্রথম অক্ষর */
    public function icon(int $size): Response
    {
        $this->guard();
        abort_unless(in_array($size, self::SIZES, true), 404);
        $maskable = request()->boolean('m');
        $path = 'pwa/icon-'.$this->iconVersion().'-'.$size.($maskable ? '-m' : '').'.png';
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            $disk->put($path, $this->drawIcon($size, $maskable));
        }

        return response($disk->get($path), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=604800']);
    }

    private function drawIcon(int $size, bool $maskable): string
    {
        [$r, $g, $b] = sscanf(app(ThemeColors::class)->all()['brand'], '#%02x%02x%02x');
        $img = imagecreatetruecolor($size, $size);
        $logo = $this->logoImage();
        if ($logo) {
            imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
            // maskable: চারপাশে ২০% নিরাপদ জায়গা (ফোন আইকন গোল/চারকোনা কাটে)
            $box = (int) round($size * ($maskable ? 0.6 : 0.8));
            $w = imagesx($logo);
            $h = imagesy($logo);
            $scale = min($box / $w, $box / $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            imagecopyresampled($img, $logo, (int) (($size - $nw) / 2), (int) (($size - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
            imagedestroy($logo);
        } else {
            imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
            // GD-এর বড় ফন্ট নেই — প্রথম অক্ষর ছোট ফন্টে এঁকে বড় করা
            $ch = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', Brand::name()) ?: 'S', 0, 1));
            $tmp = imagecreatetruecolor(9, 15);
            imagefill($tmp, 0, 0, imagecolorallocate($tmp, $r, $g, $b));
            imagestring($tmp, 5, 0, 0, $ch, imagecolorallocate($tmp, 255, 255, 255));
            $t = (int) round($size * 0.5);
            imagecopyresampled($img, $tmp, (int) (($size - $t * 0.6) / 2), (int) (($size - $t) / 2), 0, 0, (int) ($t * 0.6), $t, 9, 15);
            imagedestroy($tmp);
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    /** লোগো ফাইল (public ডিস্ক বা /public-এর ফাইল) — বাইরের URL থেকে কিছু আনা হয় না */
    private function logoImage(): ?\GdImage
    {
        $s = Brand::settings();
        foreach ([$s->get(Brand::LOGO_ROUND), $s->get(Brand::LOGO)] as $v) {
            if (! is_string($v) || $v === '' || preg_match('#^https?://#i', $v)) {
                continue;
            }
            $file = str_starts_with($v, '/') ? public_path(ltrim($v, '/')) : Storage::disk('public')->path($v);
            $real = realpath($file);
            if (! $real || ! is_file($real) || str_contains($v, '..')) {
                continue;
            }
            $data = @file_get_contents($real);
            $img = $data ? @imagecreatefromstring($data) : false;
            if ($img) {
                return $img;
            }
        }

        return null;
    }

    /** Service worker — রুট থেকে, যাতে পুরো সাইট এর আওতায় থাকে */
    public function serviceWorker(): Response
    {
        $this->guard();

        return response(view('pwa.sw', ['name' => Brand::name(), 'version' => trim((string) @file_get_contents(base_path('VERSION'))).'-'.$this->iconVersion()])->render(), 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    /** নেট না থাকলে দেখানোর পাতা (service worker আগেই রেখে দেয়) */
    public function offline(): Response
    {
        $this->guard();

        return response()->view('pwa.offline', [
            'name' => Brand::name(),
            'brand' => app(ThemeColors::class)->all()['brand'],
        ], 200, ['Cache-Control' => 'no-cache']);
    }

    /** Android অ্যাপ (TWA) — অ্যাপ আর সাইট একই মালিকের প্রমাণ; সেটিং খালি = 404 (মডিউল লাগে না: স্টাফ অ্যাপও এটাই ব্যবহার করে) */
    public function assetLinks(): JsonResponse
    {
        $statements = \App\Support\AndroidApp::statements();
        abort_unless($statements, 404);

        return response()->json($statements, 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }
}
