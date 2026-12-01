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
            'categories' => CategoryResource::collection(
                Category::active()->whereNull('parent_id')->with(['children' => fn ($q) => $q->active()])->orderBy('sort')->get()
            ),
            'locale' => app()->getLocale(),
        ]);
    }

    public function home(): JsonResponse
    {
        $limit = fn ($q, $n) => $q->limit($n)->get();

        return response()->json([
            'hero' => BannerResource::collection(Banner::active()->where('position', Banner::POSITION_HERO)->get()),
            'promos' => BannerResource::collection(Banner::active()->where('position', Banner::POSITION_PROMO)->limit(2)->get()),
            'categories' => CategoryResource::collection(
                Category::active()->where('show_on_home', true)->whereNull('parent_id')->orderBy('sort')->get()
            ),
            'popular' => ProductCardResource::collection($limit(ProductQuery::base()->where('is_featured', true)->orderBy('sort'), 8)),
            'new_arrivals' => ProductCardResource::collection($limit(ProductQuery::base()->latest('products.created_at')->orderByDesc('products.id'), 10)),
            'reviews' => ReviewResource::collection(
                Review::where('status', Review::STATUS_APPROVED)->where('show_on_home', true)->latest()->limit(6)->get()
            ),
        ]);
    }

    public function products(Request $request): AnonymousResourceCollection
    {
        $f = $request->validate([
            'category' => ['nullable', 'string', 'max:191'],
            'q' => ['nullable', 'string', 'max:100'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'in_stock' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(ProductQuery::SORTS)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
            'ids' => ['nullable', 'string', 'max:800'],
        ]);

        $page = ProductQuery::apply(ProductQuery::base(), $f)->paginate((int) ($f['per_page'] ?? 24))->withQueryString();

        return ProductCardResource::collection($page);
    }

    public function category(string $slug): CategoryResource
    {
        $category = Category::active()->where('slug', $slug)->with(['children' => fn ($q) => $q->active(), 'parent'])->firstOrFail();

        return new CategoryResource($category);
    }

    public function product(string $slug): JsonResponse
    {
        $product = ProductQuery::base()->where('slug', $slug)->with(['images', 'brand'])->firstOrFail();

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

        return response()->json(['data' => ['slug' => $page->slug, 'title' => $page->title, 'content' => \App\Support\SafeHtml::clean($page->content)]]);
    }
}
