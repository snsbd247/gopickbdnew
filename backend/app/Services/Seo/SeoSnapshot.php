<?php

namespace App\Services\Seo;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * সার্চ ইঞ্জিন আর AI crawler-এর জন্য পেজের আসল লেখা সার্ভার থেকেই (SEO অডিট 2026-12-09)।
 *
 * SPA-র HTML-এ <div id="root"> খালি থাকলে JavaScript না চালানো crawler (Bing, Facebook, ChatGPT,
 * Perplexity) কোনো লেখা, H1 বা লিংক পায় না। এখানে একই কনটেন্টের সাধারণ HTML বানানো হয়;
 * React চালু হলে createRoot() এটা নিজের রেন্ডার দিয়ে বদলে দেয় — ব্যবহারকারী আর crawler একই লেখা দেখে
 * (cloaking নয়)। শুধু পাবলিক তথ্য; দাম সার্ভারের হিসাব (effectivePrice)।
 */
class SeoSnapshot
{
    private const PRODUCT_LIMIT = 48;

    public function __construct(private SettingsRepository $settings) {}

    /** @param array{lang:string} $meta  MetaInjector::resolve()-এর ফল */
    public function render(string $path, array $meta): string
    {
        $path = '/'.ltrim($path, '/');
        $lang = $meta['lang'] ?? 'en';
        if ($path === '/bn' || str_starts_with($path, '/bn/')) {
            $path = substr($path, 3) ?: '/';
        }
        // ল্যান্ডিং পেজ, কার্ট, চেকআউট, অ্যাকাউন্ট — ইনডেক্স হয় না, স্ন্যাপশট লাগে না
        if (preg_match('#^/(lp|cart|checkout|account|order|login|register|forgot-password|reset-password|wishlist|track)(/|$)#', $path)) {
            return '';
        }

        $bn = $lang === 'bn';
        $t = fn (string $en, string $bnText) => $bn ? $bnText : $en;
        $u = fn (string $p) => ($bn ? '/bn'.($p === '/' ? '' : $p) : $p) ?: '/';

        $main = match (true) {
            $path === '/' => $this->home($t, $u),
            $path === '/products' => $this->listing($t('All Products', 'সব প্রোডাক্ট'), null, $t, $u),
            $path === '/track-order' => '<h1>'.$this->e($t('Track your order', 'অর্ডার ট্র্যাক করুন')).'</h1><p>'
                .$this->e($t('Enter your order number or mobile number to see the delivery status.', 'ডেলিভারির অবস্থা দেখতে অর্ডার নম্বর বা মোবাইল নম্বর দিন।')).'</p>',
            $path === '/cancel-order' => '<h1>'.$this->e($t('Cancel your order', 'অর্ডার বাতিল করুন')).'</h1>',
            (bool) preg_match('#^/category/([A-Za-z0-9\-_]+)$#', $path, $m) => $this->category($m[1], $t, $u),
            (bool) preg_match('#^/product/([A-Za-z0-9\-_]+)$#', $path, $m) => $this->product($m[1], $t, $u),
            (bool) preg_match('#^/page/([A-Za-z0-9\-_]+)$#', $path, $m) => $this->page($m[1]),
            default => null,
        };
        if ($main === null) {
            return '';
        }

        return '<div class="seo-snapshot container-x py-6">'.$this->header($t, $u).'<main>'.$main.'</main>'.$this->footer($u).'</div>';
    }

    private function header(callable $t, callable $u): string
    {
        $links = ['<a href="'.$u('/').'">'.$this->e(\App\Support\Brand::name()).'</a>', '<a href="'.$u('/products').'">'.$this->e($t('All Products', 'সব প্রোডাক্ট')).'</a>'];
        foreach ($this->categories() as $c) {
            $links[] = '<a href="'.$u('/category/'.$c->slug).'">'.$this->e($c->name).'</a>';
        }

        return '<header><nav aria-label="Main">'.implode(' · ', $links).'</nav></header>';
    }

    private function footer(callable $u): string
    {
        $links = Page::where('is_active', true)->orderBy('id')->get(['slug', 'title', 'content'])
            ->map(fn (Page $p) => '<a href="'.$u('/page/'.$p->slug).'">'.$this->e($p->localized('title')).'</a>')->implode(' · ');
        $phone = trim((string) $this->settings->get('general.phone'));

        return '<footer><nav aria-label="Footer">'.$links.'</nav>'.($phone ? '<p>'.$this->e($phone).'</p>' : '').'</footer>';
    }

    private function home(callable $t, callable $u): string
    {
        $lang = app()->getLocale();
        $site = \App\Support\Brand::name();
        $tagline = trim((string) $this->settings->get('general.tagline_'.$lang, ''));
        $about = trim(strip_tags((string) $this->settings->get('general.about_'.$lang, '')));
        $html = '<h1>'.$this->e($tagline ? "{$site} — {$tagline}" : $site).'</h1>'.($about ? '<p>'.$this->e($about).'</p>' : '');

        $cats = $this->categories();
        if ($cats->isNotEmpty()) {
            $html .= '<section><h2>'.$this->e($t('Shop by category', 'ক্যাটাগরি')).'</h2><ul>'
                .$cats->map(fn (Category $c) => '<li><a href="'.$u('/category/'.$c->slug).'">'.$this->e($c->name).'</a></li>')->implode('')
                .'</ul></section>';
        }

        return $html.'<section><h2>'.$this->e($t('Popular products', 'জনপ্রিয় প্রোডাক্ট')).'</h2>'.$this->productList(Product::visible(), $u).'</section>';
    }

    private function listing(string $title, ?Category $c, callable $t, callable $u): string
    {
        $q = Product::visible();
        if ($c) {
            $q->whereIn('category_id', $c->selfAndChildIds());
        }
        $intro = $c ? trim(strip_tags((string) $c->seo_description)) : '';

        return '<h1>'.$this->e($title).'</h1>'.($intro ? '<p>'.$this->e($intro).'</p>' : '').$this->productList($q, $u);
    }

    private function category(string $slug, callable $t, callable $u): ?string
    {
        $c = Category::active()->where('slug', $slug)->first();

        return $c ? $this->breadcrumb([[$t('Home', 'হোম'), $u('/')], [$c->name, null]]).$this->listing($c->name, $c, $t, $u) : null;
    }

    private function product(string $slug, callable $t, callable $u): ?string
    {
        $p = Product::visible()->where('slug', $slug)->with(['images', 'category', 'variants:id,product_id,stock'])->first();
        if (! $p) {
            return null;
        }
        $crumbs = [[$t('Home', 'হোম'), $u('/')]];
        if ($p->category) {
            $crumbs[] = [$p->category->name, $u('/category/'.$p->category->slug)];
        }
        $crumbs[] = [$p->name, null];

        $imgs = $p->images->take(6)->values()->map(fn ($img, $i) => '<img src="'.$this->e(Storage::disk('public')->url($img->path)).'" alt="'
            .$this->e($img->alt ?: $p->name.($i ? ' — '.($i + 1) : '')).'" width="600" height="600" loading="'.($i ? 'lazy' : 'eager').'">')->implode('');
        $price = '<p>'.$this->e($t('Price', 'দাম')).': <strong>'.$this->money($p->effectivePrice()).'</strong>'
            .($p->isOnSale() ? ' <del>'.$this->money((float) $p->price).'</del>' : '')
            .' — '.$this->e($p->totalStock() > 0 ? $t('In stock', 'স্টকে আছে') : $t('Out of stock', 'স্টকে নেই')).'</p>';
        $short = trim(strip_tags((string) $p->short_description));

        return $this->breadcrumb($crumbs).'<article><h1>'.$this->e($p->name).'</h1>'.$imgs.$price
            .($short ? '<p>'.$this->e($short).'</p>' : '')
            .'<section><h2>'.$this->e($t('Description', 'বিবরণ')).'</h2>'.$this->richText((string) $p->description).'</section></article>';
    }

    private function page(string $slug): ?string
    {
        $pg = Page::where('slug', $slug)->where('is_active', true)->first();

        return $pg ? '<article><h1>'.$this->e($pg->localized('title')).'</h1>'.$this->richText($pg->localized('content')).'</article>' : null;
    }

    private function productList($query, callable $u): string
    {
        $items = $query->with('mainImage')->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('id')
            ->limit(self::PRODUCT_LIMIT)->get();
        if ($items->isEmpty()) {
            return '';
        }

        return '<ul>'.$items->map(function (Product $p) use ($u) {
            $img = $p->mainImage ? '<img src="'.$this->e(Storage::disk('public')->url($p->mainImage->path)).'" alt="'.$this->e($p->name).'" width="300" height="300" loading="lazy">' : '';

            return '<li><a href="'.$u('/product/'.$p->slug).'">'.$img.$this->e($p->name).'</a> — '.$this->money($p->effectivePrice()).'</li>';
        })->implode('').'</ul>';
    }

    /** @param array<int, array{0:string,1:?string}> $items */
    private function breadcrumb(array $items): string
    {
        return '<nav aria-label="Breadcrumb"><ol>'.collect($items)->map(fn ($i) => '<li>'.($i[1] ? '<a href="'.$i[1].'">'.$this->e($i[0]).'</a>' : $this->e($i[0])).'</li>')->implode('').'</ol></nav>';
    }

    /** অ্যাডমিনের রিচ টেক্সট — শুধু নিরাপদ সাধারণ ট্যাগ, কোনো attribute নয় */
    private function richText(string $html): string
    {
        $clean = strip_tags($html, '<p><br><ul><ol><li><h2><h3><h4><strong><b><em><i><table><thead><tbody><tr><th><td>');
        $clean = preg_replace('#<(\w+)\s[^>]*>#', '<$1>', $clean); // style/onclick ইত্যাদি বাদ

        return Str::of($clean)->trim()->isEmpty() ? '' : $clean;
    }

    private function categories()
    {
        return once(fn () => Category::active()->whereNull('parent_id')->orderBy('sort')->get(['id', 'name', 'slug']));
    }

    private function money(float $v): string
    {
        return '৳'.number_format($v, $v == floor($v) ? 0 : 2);
    }

    private function e(?string $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
