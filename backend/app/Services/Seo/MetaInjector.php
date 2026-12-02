<?php

namespace App\Services\Seo;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * SPA-র index.html-এ পেজ অনুযায়ী <title>, description, Open Graph, canonical, hreflang বসায়।
 * Facebook/Messenger লিংক প্রিভিউ JavaScript চালায় না — তাই এটা সার্ভারেই করতে হয়।
 */
class MetaInjector
{
    public function __construct(private SettingsRepository $settings) {}

    /** @return array{lang:string,title:string,description:string,image:?string,url:string,type:string,alternates:array} */
    public function resolve(string $path): array
    {
        $path = '/'.ltrim($path, '/');
        $lang = 'en';
        if ($path === '/bn' || str_starts_with($path, '/bn/')) {
            $lang = 'bn';
            $path = substr($path, 3) ?: '/';
        }
        app()->setLocale($lang);

        $site = \App\Support\Brand::name();
        $tagline = (string) $this->settings->get('general.tagline_'.$lang, '');
        $meta = [
            'lang' => $lang,
            'title' => $tagline ? "{$site} — {$tagline}" : $site,
            // White-label: দোকানের "About" লেখা (Settings → General), না থাকলে সাধারণ লেখা
            'description' => (string) ($this->settings->get('general.about_'.$lang) ?: ($lang === 'bn'
                ? 'অনলাইনে অর্ডার করুন — সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।'
                : 'Shop online — cash on delivery all over Bangladesh.')),
            'image' => \App\Support\Brand::logoRound(),
            'type' => 'website',
            'jsonld' => [],
        ];

        if (preg_match('#^/product/([A-Za-z0-9\-_]+)$#', $path, $m)) {
            $p = Product::visible()->where('slug', $m[1])->with(['mainImage', 'images', 'brand:id,name', 'variants:id,product_id,stock'])
                ->withAvg('approvedReviews', 'rating')->withCount('approvedReviews')->first();
            if ($p) {
                $meta['title'] = ($p->seo_title ?: $p->name).' | '.$site;
                $meta['description'] = $p->seo_description ?: Str::limit(strip_tags((string) ($p->short_description ?: $p->description)), 180);
                $img = $p->og_image ?: $p->mainImage?->path;
                $meta['image'] = $img ? Storage::disk('public')->url($img) : $meta['image'];
                $meta['type'] = 'product';
                $meta['jsonld'][] = $this->productSchema($p, $lang, $site);
            }
        } elseif (preg_match('#^/category/([A-Za-z0-9\-_]+)$#', $path, $m)) {
            $c = Category::active()->where('slug', $m[1])->first();
            if ($c) {
                $meta['title'] = ($c->seo_title ?: $c->name).' | '.$site;
                $meta['description'] = $c->seo_description ?: $meta['description'];
                $meta['image'] = $c->image ? Storage::disk('public')->url($c->image) : $meta['image'];
            }
        } elseif (preg_match('#^/lp/([A-Za-z0-9\-_]+)(?:/thank-you)?$#', $path, $m)) {
            // ল্যান্ডিং পেজ: নিজের ভাষা, নিজের শেয়ার ছবি/শিরোনাম
            $lp = \App\Models\LandingPage::where('slug', $m[1])->with('product.mainImage')->first();
            if ($lp && $lp->status === \App\Models\LandingPage::PUBLISHED) {
                $meta['lang'] = $lp->locale;
                app()->setLocale($lp->locale);
                $meta['title'] = $lp->seo_title ?: ($lp->product?->name ?: $lp->title);
                $meta['description'] = $lp->seo_description ?: $meta['description'];
                $img = $lp->og_image ?: $lp->product?->mainImage?->path;
                $meta['image'] = $img ? Storage::disk('public')->url($img) : $meta['image'];
                $meta['type'] = 'product';
            }
        } elseif (preg_match('#^/page/([A-Za-z0-9\-_]+)$#', $path, $m)) {
            $pg = Page::where('slug', $m[1])->where('is_active', true)->first();
            if ($pg) {
                $meta['title'] = $pg->title.' | '.$site;
                $meta['description'] = Str::limit(strip_tags((string) $pg->content), 180) ?: $meta['description'];
            }
        }

        $base = rtrim(config('app.url'), '/');
        $enPath = $path === '/' ? '' : $path;
        $meta['url'] = $base.($lang === 'bn' ? '/bn'.$enPath : ($enPath ?: '/'));
        $meta['alternates'] = ['en' => $base.($enPath ?: '/'), 'bn' => $base.'/bn'.$enPath];

        if ($path === '/') {
            $meta['jsonld'][] = $this->organizationSchema($site, $base);
        }
        foreach ($meta['jsonld'] as $i => $ld) {
            if (($ld['@type'] ?? null) === 'Product') {
                $meta['jsonld'][$i]['offers']['url'] = $meta['url'];
            }
        }

        return $meta;
    }

    /** Google-এর Product rich result (দাম, স্টক, রেটিং) */
    private function productSchema(Product $p, string $lang, string $site): array
    {
        $imgs = $p->images->pluck('path')->map(fn ($x) => Storage::disk('public')->url($x))->values()->all();
        $ld = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => (string) $p->name,
            'description' => Str::limit(trim(strip_tags((string) ($p->short_description ?: $p->description))), 500),
            'image' => $imgs ?: [asset('images/logo-round.png')],
            'sku' => $p->sku ?: (string) $p->id,
            'brand' => ['@type' => 'Brand', 'name' => $p->brand?->name ?: $site],
            'offers' => [
                '@type' => 'Offer',
                'priceCurrency' => 'BDT',
                'price' => number_format($p->effectivePrice(), 2, '.', ''),
                'availability' => $p->totalStock() > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@type' => 'Organization', 'name' => $site],
            ],
        ];
        if ($p->approved_reviews_count > 0) {
            $ld['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $p->approved_reviews_avg_rating, 1),
                'reviewCount' => (int) $p->approved_reviews_count,
            ];
        }

        return $ld;
    }

    private function organizationSchema(string $site, string $base): array
    {
        $s = $this->settings;

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'OnlineStore',
            'name' => $site,
            'url' => $base.'/',
            'logo' => asset('images/logo-round.png'),
            'telephone' => $s->get('general.phone'),
            'email' => $s->get('general.email'),
            'address' => $s->get('general.address_en') ? ['@type' => 'PostalAddress', 'streetAddress' => $s->get('general.address_en'), 'addressCountry' => 'BD'] : null,
            'sameAs' => array_values(array_filter([
                $s->get('general.facebook_url'), $s->get('general.instagram_url'), $s->get('general.youtube_url'), $s->get('general.tiktok_url'),
            ])) ?: null,
        ]);
    }

    /** সেটিং-এ রাখা যাচাইয়ের কোড → [meta name, content] */
    public const VERIFICATIONS = [
        'seo.google_verification' => 'google-site-verification',
        'seo.facebook_domain_verification' => 'facebook-domain-verification',
        'seo.bing_verification' => 'msvalidate.01',
    ];

    /** @return array<int, array{0:string,1:string}> */
    public static function verifications(\App\Services\Settings\SettingsRepository $s): array
    {
        $out = [];
        foreach (self::VERIFICATIONS as $key => $name) {
            if ($code = self::cleanCode($s->get($key))) {
                $out[] = [$name, $code];
            }
        }

        return $out;
    }

    /** পুরো <meta ...> ট্যাগ পেস্ট করলেও শুধু content-এর কোডটা নেয়; অক্ষর সীমিত (নিরাপত্তা) */
    public static function cleanCode(mixed $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $v, $m)) {
            $v = $m[1];
        }

        return preg_match('/^[A-Za-z0-9_\-=+\/.:]{6,120}$/', $v) ? $v : null;
    }

    public function inject(string $html, array $meta): string
    {
        $e = fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $tags = implode("\n    ", array_filter([
            '<title>'.$e($meta['title']).'</title>',
            '<meta name="description" content="'.$e($meta['description']).'">',
            '<link rel="canonical" href="'.$e($meta['url']).'">',
            '<link rel="alternate" hreflang="en" href="'.$e($meta['alternates']['en']).'">',
            '<link rel="alternate" hreflang="bn" href="'.$e($meta['alternates']['bn']).'">',
            '<link rel="alternate" hreflang="x-default" href="'.$e($meta['alternates']['en']).'">',
            '<meta property="og:type" content="'.$e($meta['type']).'">',
            '<meta property="og:site_name" content="'.$e(\App\Support\Brand::name()).'">',
            '<meta property="og:title" content="'.$e($meta['title']).'">',
            '<meta property="og:description" content="'.$e($meta['description']).'">',
            '<meta property="og:url" content="'.$e($meta['url']).'">',
            $meta['image'] ? '<meta property="og:image" content="'.$e($meta['image']).'">' : null,
            '<meta property="og:locale" content="'.($meta['lang'] === 'bn' ? 'bn_BD' : 'en_US').'">',
            '<meta name="twitter:card" content="summary_large_image">',
            // ডোমেইন যাচাই (Google Search Console, Facebook/Meta Business, Bing) — Settings → Payment & messaging → Marketing
            ...array_map(
                fn (array $v) => '<meta name="'.$v[0].'" content="'.$e($v[1]).'">',
                self::verifications($this->settings),
            ),
            ...array_map(
                // JSON_HEX_TAG: কনটেন্টে "</script>" থাকলেও ট্যাগ ভাঙবে না
                fn (array $ld) => '<script type="application/ld+json">'.json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP).'</script>',
                $meta['jsonld'] ?? [],
            ),
        ]));

        $html = preg_replace('#<title>.*?</title>#s', '', $html, 1);
        // White-label: favicon আর ব্রাউজার-বারের রং দোকানের সেটিং থেকে
        $icon = $e(\App\Support\Brand::favicon());
        $html = preg_replace('#<link rel="icon"[^>]*>#', '<link rel="icon" href="'.$icon.'">', $html, 1);
        $html = preg_replace('#<link rel="apple-touch-icon"[^>]*>#', '<link rel="apple-touch-icon" href="'.$e(\App\Support\Brand::logoRound() ?? \App\Support\Brand::favicon()).'">', $html, 1);
        $html = preg_replace('#<meta name="theme-color"[^>]*>#', '<meta name="theme-color" content="'.$e(app(\App\Services\Theme\ThemeColors::class)->all()['brand']).'">', $html, 1);
        $html = str_replace('<!--app-meta-->', $tags, $html);

        return preg_replace('#<html([^>]*)\slang="[^"]*"#', '<html$1 lang="'.$meta['lang'].'"', $html, 1);
    }
}
