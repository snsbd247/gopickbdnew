<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** sitemap.xml, robots.txt আর Facebook ক্যাটালগ ফিড (ডায়নামিক অ্যাড) */
class SeoController extends Controller
{
    private function base(): string
    {
        return rtrim(config('app.url'), '/');
    }

    public function robots(): Response
    {
        // অনলাইন স্টোর বন্ধ (শুধু POS): সার্চ ইঞ্জিনে কিছু নয়
        if (! \App\Support\Modules::enabled('storefront')) {
            return response("User-agent: *
Disallow: /
", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /api/',
            'Disallow: /cart',
            'Disallow: /checkout',
            'Disallow: /account',
            'Disallow: /order/',
            'Disallow: /bn/cart',
            'Disallow: /bn/checkout',
            'Disallow: /bn/account',
            'Disallow: /bn/order/',
            // ল্যান্ডিং পেজ বিজ্ঞাপনের জন্য — সার্চে এলে প্রোডাক্ট পেজের সাথে ডুপ্লিকেট কনটেন্ট হয়
            'Disallow: /lp/',
            '',
            'Sitemap: '.$this->base().'/sitemap.xml',
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        if (! \App\Support\Modules::enabled('storefront')) {
            return response('<?xml version="1.0" encoding="UTF-8"?>'."
".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>'."
", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
        }
        $xml = Cache::remember('seo.sitemap', 3600, function () {
            $base = $this->base();
            $urls = [['/', now()], ['/products', now()], ['/track-order', null]];
            foreach (Category::active()->get(['slug', 'updated_at']) as $c) {
                $urls[] = ['/category/'.$c->slug, $c->updated_at];
            }
            foreach (Product::visible()->get(['id', 'slug', 'updated_at']) as $p) {
                $urls[] = ['/product/'.$p->slug, $p->updated_at];
            }
            foreach (Page::where('is_active', true)->get(['slug', 'updated_at']) as $pg) {
                $urls[] = ['/page/'.$pg->slug, $pg->updated_at];
            }

            $e = fn (string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
            foreach ($urls as [$path, $mod]) {
                $en = $base.$path;
                $bn = $base.'/bn'.($path === '/' ? '' : $path);
                foreach ([$en, $bn] as $loc) {
                    $out .= '  <url><loc>'.$e($loc).'</loc>'
                        .($mod ? '<lastmod>'.$mod->toAtomString().'</lastmod>' : '')
                        .'<xhtml:link rel="alternate" hreflang="en" href="'.$e($en).'"/>'
                        .'<xhtml:link rel="alternate" hreflang="bn" href="'.$e($bn).'"/>'
                        ."</url>\n";
                }
            }

            return $out.'</urlset>'."\n";
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Facebook / Meta Commerce ক্যাটালগ ফিড (CSV)। id = প্রোডাক্ট ID — Pixel-এর content_ids-এর সাথে মেলে।
     * ভ্যারিয়েন্ট থাকলে প্রোডাক্ট লেভেলেই একটা লাইন (দাম/স্টক প্রোডাক্টের)।
     */
    public function facebookFeed(SettingsRepository $settings): StreamedResponse
    {
        abort_unless(\App\Support\Modules::enabled('storefront'), 404);
        $base = $this->base();
        $site = \App\Support\Brand::name();

        return response()->streamDownload(function () use ($base, $site) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'title', 'description', 'availability', 'condition', 'price', 'sale_price', 'link', 'image_link', 'additional_image_link', 'brand', 'product_type', 'inventory']);
            Product::visible()->with(['images', 'brand:id,name', 'category:id,name', 'variants:id,product_id,stock'])
                ->chunkById(200, function ($products) use ($out, $base, $site) {
                    foreach ($products as $p) {
                        $imgs = $p->images->pluck('path')->map(fn ($x) => Storage::disk('public')->url($x))->values();
                        if ($imgs->isEmpty()) {
                            continue; // ছবি ছাড়া Facebook আইটেম গ্রহণ করে না
                        }
                        $stock = $p->totalStock();
                        $desc = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($p->getTranslation('description', 'en', false) ?: $p->getTranslation('short_description', 'en', false) ?: $p->getTranslation('name', 'en', false))))), 4900);
                        fputcsv($out, [
                            (string) $p->id,
                            Str::limit((string) ($p->getTranslation('name', 'en', false) ?: $p->name), 150, ''),
                            $desc ?: (string) $p->name,
                            $stock > 0 ? 'in stock' : 'out of stock',
                            'new',
                            number_format((float) $p->price, 2, '.', '').' BDT',
                            $p->isOnSale() ? number_format($p->effectivePrice(), 2, '.', '').' BDT' : '',
                            $base.'/product/'.$p->slug,
                            $imgs->first(),
                            $imgs->slice(1, 10)->implode(','),
                            $p->brand?->name ?: $site,
                            (string) ($p->category?->getTranslation('name', 'en', false) ?: ''),
                            (string) max(0, $stock),
                        ]);
                    }
                });
            fclose($out);
        }, 'facebook-catalog.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600'], 'inline');
    }
}
