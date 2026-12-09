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

    /** SPA-র পরিচিত পাথ (এর বাইরে সব 404) — frontend/src/App.tsx-এর রাউটের সাথে মিল রাখতে হবে */
    private const KNOWN = '#^/(|products|cart|checkout|track-order|cancel-order|login|register|forgot-password|reset-password|wishlist'
        .'|account(/.*)?|order/[^/]+/thank-you|track/[^/]+|category/[^/]+|product/[^/]+|page/[^/]+|lp/[^/]+(/thank-you)?)$#';

    /** সার্চে আসার দরকার নেই এমন পেজ (ব্যক্তিগত/লেনদেন/ইউটিলিটি) */
    private const NOINDEX = '#^/(cart|checkout|track-order|cancel-order|login|register|forgot-password|reset-password|wishlist|account(/.*)?|order/.*|track/.*|lp/[^/]+/thank-you)$#';

    /** @return array{lang:string,title:string,description:string,image:?string,url:string,type:string,alternates:array,status:int,robots:?string} */
    public function resolve(string $path): array
    {
        $path = '/'.ltrim($path, '/');
        $lang = 'en';
        if ($path === '/bn' || str_starts_with($path, '/bn/')) {
            $lang = 'bn';
            $path = substr($path, 3) ?: '/';
        }
        app()->setLocale($lang);
        $bn = $lang === 'bn';

        $site = \App\Support\Brand::name();
        $base = rtrim(config('app.url'), '/');
        $enPath = $path === '/' ? '' : $path;
        $url = $base.($bn ? '/bn'.$enPath : ($enPath ?: '/'));
        $tagline = (string) $this->settings->get('general.tagline_'.$lang, '');
        $about = (string) $this->settings->get('general.about_'.$lang, '');
        $default = $about ?: ($bn ? 'অনলাইনে অর্ডার করুন — সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।' : 'Shop online — cash on delivery all over Bangladesh.');

        $meta = [
            'lang' => $lang,
            'title' => $tagline ? "{$site} — {$tagline}" : $site,
            // White-label: দোকানের "About" লেখা (Settings → General), না থাকলে সাধারণ লেখা
            'description' => self::describe($default),
            'image' => \App\Support\Brand::logoRound(),
            'type' => 'website',
            'jsonld' => [],
            'status' => preg_match(self::KNOWN, $path) ? 200 : 404,
            'robots' => preg_match(self::NOINDEX, $path) ? 'noindex, follow' : null,
        ];
        $crumbs = null;

        if ($path === '/') {
            $meta['title'] = (string) ($this->settings->get('seo.home_title_'.$lang) ?: $meta['title']);
            $meta['description'] = self::describe((string) ($this->settings->get('seo.home_description_'.$lang) ?: $default));
            $meta['jsonld'][] = $this->organizationSchema($site, $base);
            $meta['jsonld'][] = $this->websiteSchema($site, $base, $lang);
        } elseif ($path === '/products') {
            $meta['title'] = $this->title($bn ? 'সব প্রোডাক্ট' : 'All Products', $site);
            $meta['description'] = self::describe(($bn ? "{$site}-এর সব প্রোডাক্ট দেখুন। " : "Browse all products at {$site}. ").$default);
            $meta['jsonld'][] = $this->collectionSchema($meta['title'], $url, Product::visible(), $lang, $base);
            $crumbs = [[$bn ? 'সব প্রোডাক্ট' : 'All Products', $url]];
        } elseif ($path === '/track-order') {
            $meta['title'] = $this->title($bn ? 'অর্ডার ট্র্যাক করুন' : 'Track Your Order', $site);
        } elseif ($path === '/cancel-order') {
            $meta['title'] = $this->title($bn ? 'অর্ডার বাতিল করুন' : 'Cancel Your Order', $site);
        } elseif (preg_match('#^/product/([A-Za-z0-9\-_]+)$#', $path, $m)) {
            $p = Product::visible()->where('slug', $m[1])->with(['mainImage', 'images', 'brand:id,name', 'category:id,name,slug', 'variants:id,product_id,stock'])
                ->withAvg('approvedReviews', 'rating')->withCount('approvedReviews')->first();
            if ($p) {
                $meta['title'] = $this->title((string) ($p->seo_title ?: $p->name), $site);
                $meta['description'] = self::describe((string) ($p->seo_description ?: $p->short_description ?: $p->description)) ?: $meta['description'];
                $img = $p->og_image ?: $p->mainImage?->path;
                $meta['image'] = $img ? Storage::disk('public')->url($img) : $meta['image'];
                $meta['type'] = 'product';
                $meta['jsonld'][] = $this->productSchema($p, $url, $base);
                $crumbs = array_values(array_filter([
                    $p->category ? [(string) $p->category->name, $base.($bn ? '/bn' : '').'/category/'.$p->category->slug] : null,
                    [(string) $p->name, $url],
                ]));
            } else {
                $meta['status'] = 404;
            }
        } elseif (preg_match('#^/category/([A-Za-z0-9\-_]+)$#', $path, $m)) {
            $c = Category::active()->where('slug', $m[1])->first();
            if ($c) {
                $meta['title'] = $this->title((string) ($c->seo_title ?: $c->name), $site);
                $meta['description'] = self::describe((string) ($c->seo_description ?: '')) ?: $meta['description'];
                $meta['image'] = $c->image ? Storage::disk('public')->url($c->image) : $meta['image'];
                $meta['jsonld'][] = $this->collectionSchema($meta['title'], $url, Product::visible()->whereIn('category_id', $c->selfAndChildIds()), $lang, $base);
                $crumbs = [[(string) $c->name, $url]];
            } else {
                $meta['status'] = 404;
            }
        } elseif (preg_match('#^/lp/([A-Za-z0-9\-_]+)(?:/thank-you)?$#', $path, $m)) {
            // ল্যান্ডিং পেজ: নিজের ভাষা, নিজের শেয়ার ছবি/শিরোনাম
            $lp = \App\Models\LandingPage::where('slug', $m[1])->with('product.mainImage')->first();
            if ($lp && $lp->status === \App\Models\LandingPage::PUBLISHED) {
                $meta['lang'] = $lp->locale;
                app()->setLocale($lp->locale);
                $meta['title'] = $lp->seo_title ?: ($lp->product?->name ?: $lp->title);
                $meta['description'] = self::describe((string) ($lp->seo_description ?: '')) ?: $meta['description'];
                $img = $lp->og_image ?: $lp->product?->mainImage?->path;
                $meta['image'] = $img ? Storage::disk('public')->url($img) : $meta['image'];
                $meta['type'] = 'product';
            } else {
                $meta['status'] = 404;
            }
        } elseif (preg_match('#^/page/([A-Za-z0-9\-_]+)$#', $path, $m)) {
            $pg = Page::where('slug', $m[1])->where('is_active', true)->first();
            if ($pg) {
                $meta['title'] = $this->title($pg->localized('title'), $site);
                $meta['description'] = self::describe($pg->localized('content')) ?: $meta['description'];
                $crumbs = [[$pg->localized('title'), $url]];
            } else {
                $meta['status'] = 404;
            }
        }

        if ($meta['status'] === 404) {
            $meta['title'] = $this->title($bn ? 'পেজ পাওয়া যায়নি' : 'Page not found', $site);
            $meta['robots'] = 'noindex, follow';
            $meta['jsonld'] = [];
            $crumbs = null;
        }
        if ($crumbs) {
            $meta['jsonld'][] = $this->breadcrumbSchema($crumbs, $base.($bn ? '/bn' : '/'), $bn ? 'হোম' : 'Home');
        }

        $meta['url'] = $url;
        $meta['alternates'] = ['en' => $base.($enPath ?: '/'), 'bn' => $base.'/bn'.$enPath];

        return $meta;
    }

    /** "নাম | দোকান" — ৬০ অক্ষরের বেশি হলে দোকানের নাম বাদ (Google কেটে দেয়) */
    private function title(string $main, string $site): string
    {
        $main = trim($main);
        $full = $main.' | '.$site;

        return mb_strlen($full) <= 60 ? $full : $main;
    }

    /** meta description: সাধারণ লেখা, ১৫৫ অক্ষরের মধ্যে শব্দের মাঝখানে না কেটে */
    public static function describe(string $text, int $max = 155): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>'], [' <br', ' </p>', ' </li>'], $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (mb_strlen($t) <= $max) {
            return $t;
        }
        $cut = mb_substr($t, 0, $max - 1);
        $sp = mb_strrpos($cut, ' ');

        return rtrim($sp > $max * 0.6 ? mb_substr($cut, 0, $sp) : $cut, " ,.;:–-|").'…';
    }

    /** বাংলাদেশি মোবাইল নম্বর → +8801XXXXXXXXX (schema-র জন্য) */
    public static function e164(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        if (preg_match('/^(?:880|0)?(1\d{9})$/', $d, $m)) {
            return '+880'.$m[1];
        }

        return $phone ?: null;
    }

    /** Google-এর Product rich result (দাম, স্টক, রেটিং) — শুধু সাইটে থাকা তথ্য */
    private function productSchema(Product $p, string $url, string $base): array
    {
        $imgs = $p->images->pluck('path')->map(fn ($x) => Storage::disk('public')->url($x))->values()->all();
        $ld = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            '@id' => $url.'#product',
            'url' => $url,
            'name' => (string) $p->name,
            'description' => self::describe((string) ($p->short_description ?: $p->description), 500),
            'image' => $imgs ?: [\App\Support\Brand::logoRound() ?? asset('images/logo-round.png')],
            'sku' => trim((string) $p->sku) ?: (string) $p->id,
            // আসল ব্র্যান্ড না থাকলে দোকানের নাম ব্র্যান্ড হিসেবে দেখানো ভুল — তখন বাদ
            'brand' => $p->brand?->name ? ['@type' => 'Brand', 'name' => $p->brand->name] : null,
            'category' => $p->category?->name ? (string) $p->category->name : null,
            'offers' => [
                '@type' => 'Offer',
                'url' => $url,
                'priceCurrency' => 'BDT',
                'price' => number_format($p->effectivePrice(), 2, '.', ''),
                'availability' => $p->totalStock() > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
                'seller' => ['@id' => $base.'/#organization'],
                // Google প্রোডাক্ট রেজাল্টে "N দিনের রিটার্ন" দেখাতে পারে
                'hasMerchantReturnPolicy' => $this->returnPolicySchema($base),
            ],
        ]);
        if ($p->approved_reviews_count > 0) {
            $ld['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $p->approved_reviews_avg_rating, 1),
                'reviewCount' => (int) $p->approved_reviews_count,
            ];
        }

        return $ld;
    }

    /** ক্যাটাগরি আর সব-প্রোডাক্ট পেজ: CollectionPage + ItemList */
    private function collectionSchema(string $name, string $url, $query, string $lang, string $base): array
    {
        $prefix = $base.($lang === 'bn' ? '/bn' : '');
        $items = $query->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('id')->limit(48)->get(['id', 'slug', 'name']);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $name,
            'url' => $url,
            'isPartOf' => ['@id' => $base.'/#website'],
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => $items->count(),
                'itemListElement' => $items->values()->map(fn (Product $p, int $i) => [
                    '@type' => 'ListItem', 'position' => $i + 1, 'url' => $prefix.'/product/'.$p->slug, 'name' => (string) $p->name,
                ])->all(),
            ],
        ];
    }

    /** @param array<int, array{0:string,1:string}> $items */
    private function breadcrumbSchema(array $items, string $home, string $homeLabel): array
    {
        $all = array_merge([[$homeLabel, $home]], $items);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($all)->values()->map(fn ($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]])->all(),
        ];
    }

    private function websiteSchema(string $site, string $base, string $lang): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => $base.'/#website',
            'url' => $base.'/',
            'name' => $site,
            'inLanguage' => ['en', 'bn'],
            'publisher' => ['@id' => $base.'/#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $base.($lang === 'bn' ? '/bn' : '').'/products?q={search_term_string}'],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    private function organizationSchema(string $site, string $base): array
    {
        $s = $this->settings;
        $phone = self::e164($s->get('general.phone'));
        $logo = \App\Support\Brand::logo() ?? \App\Support\Brand::logoRound() ?? asset('images/logo-round.png');

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'OnlineStore',
            '@id' => $base.'/#organization',
            'name' => $site,
            'url' => $base.'/',
            'logo' => $logo,
            'image' => $logo,
            'telephone' => $phone,
            'email' => $s->get('general.email') ?: null,
            'address' => $s->get('general.address_en') ? ['@type' => 'PostalAddress', 'streetAddress' => $s->get('general.address_en'), 'addressCountry' => 'BD'] : null,
            'areaServed' => ['@type' => 'Country', 'name' => 'Bangladesh'],
            'contactPoint' => $phone ? [
                '@type' => 'ContactPoint', 'telephone' => $phone, 'contactType' => 'customer service',
                'areaServed' => 'BD', 'availableLanguage' => ['en', 'bn'],
            ] : null,
            'sameAs' => array_values(array_filter([
                $s->get('general.facebook_url'), $s->get('general.instagram_url'), $s->get('general.youtube_url'), $s->get('general.tiktok_url'),
            ])) ?: null,
            'hasMerchantReturnPolicy' => $this->returnPolicySchema($base),
        ]);
    }

    /** রিটার্ন পলিসি — দিন Settings → General → Returns থেকে (Google সার্চে "N দিনের মধ্যে রিটার্ন" দেখাতে পারে) */
    private function returnPolicySchema(string $base): array
    {
        $days = \App\Services\Returns\ReturnService::windowDays();
        $slug = rescue(fn () => \App\Models\Page::where('slug', 'like', '%return%')->value('slug'), null, false);

        return array_filter([
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'BD',
            'returnPolicyCategory' => $days > 0
                ? 'https://schema.org/MerchantReturnFiniteReturnWindow'
                : 'https://schema.org/MerchantReturnNotPermitted',
            'merchantReturnDays' => $days > 0 ? $days : null,
            'merchantReturnLink' => $slug ? $base.'/page/'.$slug : null,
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
            ! empty($meta['robots']) ? '<meta name="robots" content="'.$e($meta['robots']).'">' : null,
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
            $meta['image'] ? '<meta property="og:image:alt" content="'.$e($meta['title']).'">' : null,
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
