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

    /** IndexNow-এর key ফাইল: `/{key}.txt` — সেটিং-এর key মিললে শুধু key লেখা, না মিললে 404 */
    public function indexNowKey(string $key, SettingsRepository $s): Response
    {
        abort_unless(hash_equals((string) $s->get(\App\Services\Seo\IndexNow::KEY, ''), $key), 404);

        return response($key, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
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
            'Disallow: /bn/lp/',
            '',
            'Sitemap: '.$this->base().'/sitemap.xml',
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * llms.txt (SEO অডিট 2026-12-09): AI সার্চ/অ্যাসিস্ট্যান্টের জন্য দোকানের সংক্ষিপ্ত Markdown পরিচিতি।
     * সব তথ্য সেটিং আর ক্যাটালগ থেকে (white-label) — কোনো দোকানের নাম কোডে নেই।
     */
    public function llms(SettingsRepository $s): Response
    {
        abort_unless(\App\Support\Modules::enabled('storefront'), 404);
        $md = Cache::remember('seo.llms', 3600, function () use ($s) {
            $base = $this->base();
            $site = \App\Support\Brand::name();
            $one = fn (?string $v) => trim(preg_replace('/\s+/u', ' ', strip_tags((string) $v)));
            $about = $one($s->get('general.about_en')) ?: 'Online shop in Bangladesh with cash on delivery.';
            $lines = ['# '.$site, '', '> '.$about, ''];
            $lines[] = 'Website languages: English ('.$base.'/) and Bangla ('.$base.'/bn). Prices are in Bangladeshi Taka (BDT).';
            $lines[] = '';
            $cats = Category::active()->whereNull('parent_id')->orderBy('sort')->get();
            if ($cats->isNotEmpty()) {
                $lines[] = '## Categories';
                foreach ($cats as $c) {
                    $lines[] = '- ['.$one($c->getTranslation('name', 'en')).']('.$base.'/category/'.$c->slug.')';
                }
                $lines[] = '';
            }
            $lines[] = '## Products';
            foreach (Product::visible()->orderByDesc('is_featured')->orderBy('sort')->limit(100)->get() as $p) {
                $lines[] = '- ['.$one($p->getTranslation('name', 'en')).']('.$base.'/product/'.$p->slug.'): '.number_format($p->effectivePrice()).' BDT';
            }
            $lines[] = '';
            $pages = Page::where('is_active', true)->orderBy('id')->get();
            if ($pages->isNotEmpty()) {
                $lines[] = '## Policies and information';
                foreach ($pages as $pg) {
                    $lines[] = '- ['.$one($pg->getTranslation('title', 'en')).']('.$base.'/page/'.$pg->slug.')';
                }
                $lines[] = '';
            }
            $contact = array_filter([
                $s->get('general.phone') ? 'Phone: '.$s->get('general.phone') : null,
                $s->get('general.email') ? 'Email: '.$s->get('general.email') : null,
                $s->get('general.address_en') ? 'Address: '.$one($s->get('general.address_en')) : null,
            ]);
            if ($contact) {
                $lines[] = '## Contact';
                foreach ($contact as $c) {
                    $lines[] = '- '.$c;
                }
            }

            return implode("\n", $lines)."\n";
        });

        return response($md, 200, ['Content-Type' => 'text/markdown; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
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
            // lastmod = সত্যিকারের শেষ বদল (রিকোয়েস্টের সময় নয়); track-order ইউটিলিটি পেজ — সাইটম্যাপে নয় (SEO অডিট 2026-12-09)
            $latest = Product::visible()->max('products.updated_at');
            $latest = $latest ? \Illuminate\Support\Carbon::parse($latest) : null;
            $urls = [['/', $latest, []], ['/products', $latest, []]];
            foreach (Category::active()->get(['slug', 'updated_at', 'image']) as $c) {
                $urls[] = ['/category/'.$c->slug, $c->updated_at, $c->image ? [$c->image] : []];
            }
            foreach (Product::visible()->with('images:id,product_id,path,sort')->get(['id', 'slug', 'updated_at']) as $p) {
                $urls[] = ['/product/'.$p->slug, $p->updated_at, $p->images->pluck('path')->take(10)->all()];
            }
            foreach (Page::where('is_active', true)->get(['slug', 'updated_at']) as $pg) {
                $urls[] = ['/page/'.$pg->slug, $pg->updated_at, []];
            }

            $e = fn (string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";
            foreach ($urls as [$path, $mod, $imgs]) {
                $en = $base.$path;
                $bn = $base.'/bn'.($path === '/' ? '' : $path);
                // প্রোডাক্ট/ক্যাটাগরির ছবি — Google Images-এ খুঁজে পেতে
                $images = collect($imgs)->map(fn ($x) => '<image:image><image:loc>'.$e(Storage::disk('public')->url($x)).'</image:loc></image:image>')->implode('');
                foreach ([$en, $bn] as $loc) {
                    $out .= '  <url><loc>'.$e($loc).'</loc>'
                        .($mod ? '<lastmod>'.$mod->toAtomString().'</lastmod>' : '')
                        .'<xhtml:link rel="alternate" hreflang="en" href="'.$e($en).'"/>'
                        .'<xhtml:link rel="alternate" hreflang="bn" href="'.$e($bn).'"/>'
                        .'<xhtml:link rel="alternate" hreflang="x-default" href="'.$e($en).'"/>'
                        .$images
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
