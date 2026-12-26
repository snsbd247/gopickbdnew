<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\BannerResource;
use App\Http\Resources\Api\CategoryResource;
use App\Http\Resources\Api\ProductCardResource;
use App\Http\Resources\Api\ProductDetailResource;
use App\Http\Resources\Api\ReviewResource;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Review;
use App\Services\Catalog\ProductQuery;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class CatalogController extends Controller
{
    /** সাইটের পাবলিক সেটিংস (যোগাযোগ, সোশ্যাল) + মেনুর ক্যাটাগরি */
    public function bootstrap(SettingsRepository $settings): JsonResponse
    {
        return response()->json([
            'settings' => $settings->publicSettings(),
            'brand' => \App\Support\Brand::forApi(),
            'categories' => CategoryResource::collection(
                Category::active()->whereNull('parent_id')->with(['children' => fn ($q) => $q->active()])->orderBy('sort')->get()
            ),
            'pages' => Page::footerLinks(),
            'locale' => app()->getLocale(),
            // ওয়েবসাইটে ওয়ারেন্টি চেক (মডিউল serials, v1.33.0)
            'warranty_check' => \App\Http\Controllers\Api\Storefront\WarrantyController::enabled(),
            'repair_check' => \App\Services\Repair\Repairs::on(), // মেরামতের অবস্থা: /repair (v1.45.0)
            // Customer app (PWA, v1.31.0): মডিউল চালু থাকলে অ্যাপ ইনস্টল + নোটিফিকেশনের পাবলিক key
            'app' => \App\Services\Push\Push::on()
                ? ['push_key' => rescue(fn () => app(\App\Services\Push\WebPush::class)->publicKey(), null, report: true)]
                : null,
        ]);
    }

    public function home(): JsonResponse
    {
        $limit = fn ($q, $n) => $q->limit($n)->get();
        $settings = app(SettingsRepository::class);

        $lang = app()->getLocale();
        $tagline = (string) $settings->get('general.tagline_'.$lang, '');

        return response()->json([
            // হোমপেজের H1 (SEO): Settings → Integrations → "Homepage in Google search", না থাকলে দোকানের নাম + tagline
            'title' => (string) ($settings->get('seo.home_title_'.$lang) ?: (\App\Support\Brand::name().($tagline ? ' — '.$tagline : ''))),
            // অ্যাডমিন (Settings → Homepage) থেকে সেকশন দেখানো/লুকানো
            'show' => [
                'categories' => (bool) $settings->get('homepage.show_popular_categories', true),
                'popular' => (bool) $settings->get('homepage.show_popular_products', true),
            ],
            'hero' => BannerResource::collection(Banner::active()->where('position', Banner::POSITION_HERO)->get()),
            'promos' => BannerResource::collection(Banner::active()->where('position', Banner::POSITION_PROMO)->limit(2)->get()),
            // মালিকের নির্দেশ: এক লাইনে ৭টা × ২ = ১৪টা (মূল বা সাব — অ্যাডমিনের "Home" টগল আর ক্রম অনুযায়ী)
            'categories' => CategoryResource::collection(
                Category::active()->where('show_on_home', true)->orderByRaw('parent_id is not null')->orderBy('sort')->orderBy('id')->limit(14)->get()
            ),
            // Flash sale (মডিউল offers): এখন চলা flash অফারের পণ্য, সবচেয়ে আগে যেটা শেষ হবে আগে
            'flash' => $this->flashSale(),
            // এক লাইনে ৫টা × ২ = ১০টা Featured
            'popular' => ProductCardResource::collection($limit(ProductQuery::base()->where('is_featured', true)->orderBy('sort')->orderByDesc('products.id'), 10)),
            // অ্যাডমিন থেকে বাছাই করা ক্যাটাগরি সেকশন, প্রতিটায় ১০টা
            'sections' => app(\App\Services\Catalog\HomeSections::class)->build(app()->getLocale())
                ->map(fn ($s) => ['id' => $s['id'], 'title' => $s['title'], 'slug' => $s['slug'], 'products' => ProductCardResource::collection($s['products'])])->values(),
            'reviews' => ReviewResource::collection(
                Review::where('status', Review::STATUS_APPROVED)->where('show_on_home', true)->latest()->limit(6)->get()
            ),
        ]);
    }

    private function flashSale(): ?array
    {
        if (! \App\Services\Marketing\Offers::on()) {
            return null;
        }
        $offers = app(\App\Services\Marketing\Offers::class)->running('web')->where('type', \App\Models\Offer::FLASH)
            ->filter(fn ($o) => $o->state() === 'running')->sortBy(fn ($o) => $o->ends_at?->timestamp ?? PHP_INT_MAX);
        if ($offers->isEmpty()) {
            return null;
        }
        $ids = $offers->pluck('product_id')->unique()->take(10)->all();
        $products = ProductQuery::base()->whereIn('products.id', $ids)->get()->sortBy(fn ($p) => array_search($p->id, $ids))->values();
        $cards = ProductCardResource::collection($products)->resolve();
        $cards = array_values(array_filter($cards, fn ($c) => ! empty($c['flash'])));

        return $cards ? ['ends_at' => $offers->first()->ends_at?->toIso8601String(), 'products' => $cards] : null;
    }

    public function products(Request $request): AnonymousResourceCollection
    {
        $f = $request->validate([
            'category' => ['nullable', 'string', 'max:191'],
            'cats' => ['nullable', 'string', 'max:2000'],
            'q' => ['nullable', 'string', 'max:100'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'in_stock' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(ProductQuery::SORTS)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
            'ids' => ['nullable', 'string', 'max:800'],
            'vendor' => ['nullable', 'string', 'max:191'],
        ]);

        $page = ProductQuery::apply(ProductQuery::base(), $f)->paginate((int) ($f['per_page'] ?? 24))->withQueryString();

        $res = ProductCardResource::collection($page);
        if (! empty($f['vendor']) && \App\Services\Marketplace\VendorService::on()
            && ($v = \App\Models\Vendor::where('slug', $f['vendor'])->where('status', 'approved')->first())) {
            $res->additional(['vendor' => ['name' => $v->shop_name, 'slug' => $v->slug, 'logo' => $v->logoUrl(), 'description' => $v->description]]);
        }

        return $res;
    }

    public function category(string $slug): CategoryResource
    {
        $category = Category::active()->where('slug', $slug)->with(['children' => fn ($q) => $q->active(), 'parent'])->firstOrFail();

        return new CategoryResource($category);
    }

    public function product(string $slug): JsonResponse
    {
        $product = ProductQuery::base()->where('slug', $slug)->with(['images', 'brand', 'vendor'])->firstOrFail();

        $related = ProductQuery::base()
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->inRandomOrder()->limit(4)->get();

        $reviews = $product->approvedReviews()->latest()->limit(10)->get();

        return response()->json([
            'data' => new ProductDetailResource($product),
            'related' => ProductCardResource::collection($related),
            'reviews' => ReviewResource::collection($reviews),
        ]);
    }

    public function page(string $slug): JsonResponse
    {
        $page = Page::where('slug', $slug)->where('is_active', true)->firstOrFail();

        // এক ভাষার লেখা খালি হলে অন্য ভাষারটা; খালি শিরোনাম ট্যাগ বাদ
        $content = preg_replace('#<h([1-6])[^>]*>\s*</h\1>#i', '', \App\Support\SafeHtml::clean($page->localized('content')));

        return response()->json(['data' => ['slug' => $page->slug, 'title' => $page->localized('title'), 'content' => $content]]);
    }
}
