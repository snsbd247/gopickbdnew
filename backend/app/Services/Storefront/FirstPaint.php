<?php

namespace App\Services\Storefront;

use App\Http\Controllers\Api\Storefront\CatalogController;
use Illuminate\Http\JsonResponse;

/**
 * স্টোরের প্রথম পেইন্ট দ্রুত (PageSpeed, v1.55.1)।
 *
 * আগে ধাপগুলো একটার পর একটা চলত: HTML → মূল JS → পেজের JS → API → ব্যানারের ছবি। এখন সার্ভার HTML-এই
 * (১) পেজের JS, ফন্ট আর ব্যানার আগে নামাতে বলে, (২) bootstrap আর হোমপেজের তথ্য (API-র হুবহু একই JSON) পাঠায়।
 * শুধু পাবলিক তথ্য — কাস্টমার বা কার্টের কিছু নয়। কোনো ধাপ ব্যর্থ হলে পেজ আগের মতো API থেকেই চলে।
 */
class FirstPaint
{
    /** পেজের শুরু => React ফাইল (frontend/src/App.tsx-এর preloadPage()-এর সাথে মিল) */
    private const PAGES = [
        '#^$#' => 'HomePage',
        '#^(products$|category/)#' => 'ListingPage',
        '#^product/#' => 'ProductPage',
        '#^page/#' => 'StaticPage',
        '#^cart$#' => 'CartPage',
        '#^checkout$#' => 'CheckoutPage',
    ];

    private const FONTS = ['src/fonts/hind-400-latin.woff2', 'src/fonts/baloo-latin.woff2'];

    public function apply(string $html, string $path): string
    {
        $path = trim($path, '/');
        $landing = str_starts_with($path, 'lp/');
        $data = $landing ? [] : $this->data($path);

        $head = $this->preloads($path, $landing);
        $b = $data['home']->hero[0] ?? null;
        if (is_string($b->image ?? null) && $b->image !== '') {
            // frontend/src/lib/banner.ts-এর srcset/sizes-এর সাথে হুবহু মিল — নইলে ব্যানার দুবার নামে
            $set = array_filter([($b->image_sm ?? null) ? $b->image_sm.' 800w' : null, ($b->image_md ?? null) ? $b->image_md.' 1200w' : null]);
            $head = '<link rel="preload" as="image" fetchpriority="high" href="'.e($b->image).'"'
                .($set ? ' imagesrcset="'.e(implode(', ', [...$set, $b->image.' 1600w'])).'" imagesizes="(min-width: 1200px) 1152px, 100vw"' : '').'>'.$head;
        }
        $html = $this->inlineCss($html);
        if ($head !== '') {
            $html = str_replace('</head>', $head.'</head>', $html);
        }
        if ($data) {
            // JSON_HEX_TAG: পণ্যের নামে </script> থাকলেও ট্যাগ ভাঙে না
            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRESERVE_ZERO_FRACTION);
            if ($json !== false) {
                $html = str_replace('</body>', '<script>window.__DATA__='.$json.'</script></body>', $html);
            }
        }

        return $html;
    }

    /** @return array{bootstrap?: \stdClass, home?: \stdClass} */
    private function data(string $path): array
    {
        return rescue(function () use ($path) {
            $api = app(CatalogController::class);
            $read = fn (JsonResponse $r) => json_decode((string) $r->getContent(), flags: JSON_THROW_ON_ERROR);
            $out = ['bootstrap' => $read(app()->call([$api, 'bootstrap']))];
            if ($path === '') {
                $out['home'] = $read(app()->call([$api, 'home']));
            }

            return $out;
        }, [], report: true);
    }

    /**
     * CSS HTML-এর ভেতরেই (gzip-এ ~১২ KB, v1.55.2): আলাদা ফাইলের অপেক্ষায় পেজ সাদা থাকে না।
     * ফাইল না পেলে বা ভেতরে </style থাকলে আগের link-ই থাকে।
     */
    private function inlineCss(string $html): string
    {
        return (string) preg_replace_callback('#<link rel="stylesheet"[^>]*href="/app/(assets/[\w.-]+\.css)"[^>]*>#', function (array $m) {
            $css = (string) @file_get_contents(public_path('app/'.$m[1]));

            return $css === '' || stripos($css, '</style') !== false ? $m[0] : '<style data-app>'.$css.'</style>';
        }, $html);
    }

    private function preloads(string $path, bool $landing): string
    {
        $manifest = json_decode((string) @file_get_contents(public_path('app/manifest.json')), true);
        if (! is_array($manifest)) {
            return '';
        }
        $entries = $landing ? ['src/pages/LandingPage.tsx'] : ['src/components/StoreLayout.tsx'];
        foreach ($landing ? [] : self::PAGES as $re => $page) {
            if (preg_match($re, $path)) {
                $entries[] = "src/pages/{$page}.tsx";
            }
        }
        $files = [];
        $walk = function (string $key) use (&$walk, &$files, $manifest) {
            $m = $manifest[$key] ?? null;
            // মূল JS (isEntry) তো HTML-এই আছে
            if (! $m || isset($files[$key]) || ($m['isEntry'] ?? false)) {
                return;
            }
            $files[$key] = $m['file'];
            array_map($walk, $m['imports'] ?? []);
        };
        array_map($walk, $entries);

        $tags = '';
        foreach (self::FONTS as $f) {
            if ($file = $manifest[$f]['file'] ?? null) {
                $tags .= '<link rel="preload" as="font" type="font/woff2" crossorigin href="/app/'.e($file).'">';
            }
        }
        foreach ($files as $file) {
            $tags .= '<link rel="modulepreload" crossorigin href="/app/'.e($file).'">';
        }

        return $tags;
    }
}
