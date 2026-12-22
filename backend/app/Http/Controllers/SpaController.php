<?php

namespace App\Http\Controllers;

use App\Services\Seo\MetaInjector;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * React স্টোরফ্রন্ট সার্ভ করে (public/app/index.html — Vite build আউটপুট),
 * সাথে পেজ অনুযায়ী meta tag বসিয়ে দেয়।
 */
class SpaController extends Controller
{
    /** ছোট লিংক /p/{id} → প্রোডাক্ট পেজ (SMS-এ জায়গা বাঁচাতে, v1.39.1) */
    public function shortProduct(int $product): \Illuminate\Http\RedirectResponse
    {
        $slug = \App\Models\Product::whereKey($product)->value('slug');

        return redirect($slug ? '/product/'.$slug : '/', 302);
    }

    /** ছোট লিংক /l/{id} → ল্যান্ডিং পেজ (কিছু slug ১০০+ অক্ষর — SMS ২টা হয়ে যেত) */
    public function shortLanding(int $page): \Illuminate\Http\RedirectResponse
    {
        $slug = \App\Models\LandingPage::whereKey($page)->value('slug');

        return redirect($slug ? '/lp/'.$slug : '/', 302);
    }

    public function __invoke(Request $request, MetaInjector $meta): \Symfony\Component\HttpFoundation\Response
    {
        // শাখার কম্পিউটারে দোকানের ওয়েবসাইট নয়, শুধু অ্যাডমিন/POS
        if (\App\Sync\Node::isLocal()) {
            return redirect('/admin');
        }
        // /en আর /en/... = ডিফল্ট ভাষা — ডুপ্লিকেট URL না রেখে মূল ঠিকানায় (SEO অডিট 2026-12-09)
        $p = trim($request->path(), '/');
        // v1.39.0: English only — old /bn links go to the same page without /bn
        if (in_array($p, ['en', 'bn'], true) || str_starts_with($p, 'en/') || str_starts_with($p, 'bn/')) {
            $qs = $request->getQueryString();

            return redirect('/'.ltrim(substr($p, 2), '/').($qs ? '?'.$qs : ''), 301);
        }
        // অনলাইন স্টোর বন্ধ (শুধু POS — plan.md §১৪.গ): দোকানের পরিচয় পাতা
        if (! \App\Support\Modules::enabled('storefront')) {
            return $this->shopInfo($request);
        }

        $index = public_path('app/index.html');

        if (! is_file($index)) {
            return response(
                'Storefront build not found. Run: cd frontend && npm run build (or use the Vite dev server at :5173).',
                503,
                ['Content-Type' => 'text/plain; charset=UTF-8'],
            );
        }

        $resolved = $meta->resolve($request->path());
        $html = $meta->inject((string) file_get_contents($index), $resolved);
        // সার্চ ইঞ্জিন/AI crawler-এর জন্য পেজের লেখা (React চালু হলে এটা বদলে নিজের রেন্ডার বসায়)
        $snapshot = rescue(fn () => app(\App\Services\Seo\SeoSnapshot::class)->render($request->path(), $resolved), '', report: true);
        if ($snapshot !== '') {
            $html = str_replace('<div id="root"></div>', '<div id="root">'.$snapshot.'</div>', $html);
        }
        // অ্যাডমিনের Theme colors (প্রথম পেইন্টেই নতুন রং)
        $theme = rescue(fn () => app(\App\Services\Theme\ThemeColors::class)->styleTag(), '', report: false);
        if ($theme !== '') {
            $html = str_replace('</head>', $theme.'</head>', $html);
        }
        // ওয়েবসাইটের লেআউট (Settings → Theme): full হলে CSS-এ container-এর সীমা থাকে না
        if (\App\Services\Theme\ThemeColors::fullWidth()) {
            $html = preg_replace('/<html\b/','<html data-layout="full"', $html, 1);
        }
        // মোবাইলে প্রতি সারিতে ৩টা প্রোডাক্ট (Settings → Theme) — CSS-এ ছোট কার্ড
        if (\App\Services\Theme\ThemeColors::mobileCols() === 3) {
            $html = preg_replace('/<html\b/', '<html data-mcols="3"', $html, 1);
        }
        // White-label: লোগো/নাম পেজের সাথেই — API আসার আগেই হেডারে লোগো দেখা যায়
        $brand = rescue(fn () => \App\Support\Brand::forApi(), null, report: false);
        if ($brand) {
            $json = json_encode($brand, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
            $html = str_replace('</head>', '<script>window.__BRAND__='.$json.'</script></head>', $html);
        }

        // Customer app (PWA, v1.31.0): manifest + থিম রং + service worker
        if (\App\Services\Push\Push::on()) {
            $color = rescue(fn () => app(\App\Services\Theme\ThemeColors::class)->all()['brand'], '#000000', report: false);
            $tags = '<link rel="manifest" href="/manifest.webmanifest"><meta name="theme-color" content="'.e($color).'">'
                .'<link rel="apple-touch-icon" href="/pwa-icon-192.png"><meta name="mobile-web-app-capable" content="yes">'
                .'<script>if("serviceWorker"in navigator){addEventListener("load",function(){navigator.serviceWorker.register("/sw.js",{scope:"/"}).catch(function(){})})}</script>';
            $html = str_replace('</head>', $tags.'</head>', $html);
        }

        // অজানা পাথ বা মুছে যাওয়া প্রোডাক্ট/ক্যাটাগরি/পেজ: আসল 404 (React নিজের "পাওয়া যায়নি" দেখায়)
        return response($html, $resolved['status'] ?? 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache, private',
        ]);
    }

    private function shopInfo(Request $request): Response
    {
        $set = app(\App\Services\Settings\SettingsRepository::class);
        $g = fn (string $k) => trim((string) $set->get('general.'.$k));
        $bn = false; // English only (v1.39.0)
        $pick = fn (string $k) => $g($k.'_en') ?: $g($k.'_bn');
        $link = fn (string $v) => preg_match('#^https?://#i', $v) ? $v : null;
        $colors = app(\App\Services\Theme\ThemeColors::class)->all();
        $social = array_filter([
            'Facebook' => $link($g('facebook_url')),
            'Messenger' => $link($g('messenger_url')),
            'WhatsApp' => $g('whatsapp_number') ? 'https://wa.me/'.preg_replace('/\D/', '', $g('whatsapp_number')) : null,
            'Instagram' => $link($g('instagram_url')),
            'YouTube' => $link($g('youtube_url')),
            'TikTok' => $link($g('tiktok_url')),
        ]);

        return response()->view('storefront.shop-info', [
            'bn' => $bn,
            'name' => \App\Support\Brand::name(),
            'logo' => \App\Support\Brand::logo(),
            'favicon' => \App\Support\Brand::favicon(),
            'tagline' => $pick('tagline'),
            'about' => $pick('about'),
            'address' => $pick('address'),
            'phone' => $g('phone'),
            'email' => $g('email'),
            'hours' => $g('opening_hours'),
            'map' => $link($g('map_url')),
            'social' => $social,
            'brand' => $colors['brand'],
            'dark' => $colors['brand_dark'],
        ], 200, ['Cache-Control' => 'no-cache, private']);
    }
}
