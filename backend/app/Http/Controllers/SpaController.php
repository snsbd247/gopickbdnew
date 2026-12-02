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
    public function __invoke(Request $request, MetaInjector $meta): Response
    {
        $index = public_path('app/index.html');

        if (! is_file($index)) {
            return response(
                'Storefront build not found. Run: cd frontend && npm run build (or use the Vite dev server at :5173).',
                503,
                ['Content-Type' => 'text/plain; charset=UTF-8'],
            );
        }

        $html = $meta->inject((string) file_get_contents($index), $meta->resolve($request->path()));
        // অ্যাডমিনের Theme colors (প্রথম পেইন্টেই নতুন রং)
        $theme = rescue(fn () => app(\App\Services\Theme\ThemeColors::class)->styleTag(), '', report: false);
        if ($theme !== '') {
            $html = str_replace('</head>', $theme.'</head>', $html);
        }
        // White-label: লোগো/নাম পেজের সাথেই — API আসার আগেই হেডারে লোগো দেখা যায়
        $brand = rescue(fn () => \App\Support\Brand::forApi(), null, report: false);
        if ($brand) {
            $json = json_encode($brand, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
            $html = str_replace('</head>', '<script>window.__BRAND__='.$json.'</script></head>', $html);
        }

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache, private',
        ]);
    }
}
