<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * স্টোরফ্রন্টের প্রোডাক্ট লিস্ট: ক্যাটাগরি, সার্চ, দাম, স্টক, সর্টিং।
 * কার্যকর দাম = sale_price (যদি price-এর চেয়ে কম) নইলে price — SQL-এ একই নিয়ম।
 */
class ProductQuery
{
    public const SORTS = ['newest', 'price_asc', 'price_desc', 'popular'];

    public static function base(): Builder
    {
        return Product::query()
            ->visible()
            ->with(['mainImage', 'category', 'variants'])
            ->withAvg('approvedReviews', 'rating')
            ->withCount('approvedReviews');
    }

    public static function effectivePriceSql(): string
    {
        return 'CASE WHEN products.sale_price IS NOT NULL AND products.sale_price > 0 AND products.sale_price < products.price THEN products.sale_price ELSE products.price END';
    }

    public static function apply(Builder $q, array $f): Builder
    {
        if (! empty($f['category'])) {
            $cat = Category::active()->where('slug', $f['category'])->first();
            $q->whereIn('category_id', $cat ? $cat->selfAndChildIds() : [0]);
        }

        // সাইডবারের টিক-মার্ক: একাধিক ক্যাটাগরি (কমা দিয়ে slug) — যেকোনোটায় থাকলেই দেখাবে
        $slugs = array_values(array_filter(array_map('trim', explode(',', (string) ($f['cats'] ?? '')))));
        if ($slugs) {
            $ids = Category::active()->whereIn('slug', array_slice($slugs, 0, 30))->get()
                ->flatMap(fn (Category $c) => $c->selfAndChildIds())->unique()->values()->all();
            $q->whereIn('category_id', $ids ?: [0]);
        }

        if (! empty($f['q'])) {
            // বড়-ছোট অক্ষর আর শব্দের ক্রম যা-ই হোক (App\Support\ProductSearch)
            \App\Support\ProductSearch::apply($q, (string) $f['q'], $q->getModel()->getTable());
        }

        $price = self::effectivePriceSql();
        if (isset($f['min_price']) && is_numeric($f['min_price'])) {
            $q->whereRaw("({$price}) >= ?", [(float) $f['min_price']]);
        }
        if (isset($f['max_price']) && is_numeric($f['max_price'])) {
            $q->whereRaw("({$price}) <= ?", [(float) $f['max_price']]);
        }

        if (! empty($f['in_stock']) && \App\Support\Branches::enabled()) {
            // Multi-branch: ওয়েবসাইটে শুধু Online গুদামের স্টক
            $q->whereExists(fn ($w) => $w->selectRaw('1')->from('warehouse_stocks')->whereColumn('warehouse_stocks.product_id', 'products.id')
                ->where('warehouse_stocks.warehouse_id', \App\Support\Branches::onlineWarehouse()->id)->where('warehouse_stocks.qty', '>', 0));
        } elseif (! empty($f['in_stock'])) {
            $q->where(fn (Builder $s) => $s
                ->where(fn ($a) => $a->where('has_variants', false)->where('stock', '>', 0))
                ->orWhere(fn ($b) => $b->where('has_variants', true)
                    ->whereHas('variants', fn ($v) => $v->where('stock', '>', 0))));
        }

        if (! empty($f['ids'])) {
            $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $f['ids']))), 0, 100);
            $q->whereIn('products.id', $ids ?: [0]);
        }

        // একটা ভেন্ডরের সব প্রোডাক্ট ("Sold by" লিংক — ফেজ ১৫)
        if (! empty($f['vendor'])) {
            $q->whereIn('products.vendor_id', \App\Models\Vendor::where('slug', $f['vendor'])->where('status', 'approved')->select('id'));
        }

        if (! empty($f['featured'])) {
            $q->where('is_featured', true);
        }

        match ($f['sort'] ?? 'newest') {
            'price_asc' => $q->orderByRaw("({$price}) asc"),
            'price_desc' => $q->orderByRaw("({$price}) desc"),
            'popular' => $q->orderByDesc('is_featured')->orderByDesc(
                DB::raw('(select count(*) from reviews where reviews.product_id = products.id and reviews.status = \'approved\')')
            )->orderBy('sort'),
            default => $q->latest('products.created_at')->orderByDesc('products.id'),
        };

        return $q;
    }
}
