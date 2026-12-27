<?php

namespace App\Http\Resources\Api;

use App\Models\Product;
use App\Services\Media\SmallImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** লিস্ট আর কার্ডে দেখানোর জন্য হালকা প্রোডাক্ট তথ্য */
class ProductCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Product $p */
        $p = $this->resource;
        $image = $p->relationLoaded('mainImage') ? $p->mainImage : $p->mainImage()->first();

        // Flash sale (মডিউল offers): চলার সময় দাম কম, সাথে কবে শেষ
        $flash = app(\App\Services\Marketing\Offers::class)->flashInfo($p);

        return [
            'id' => $p->id,
            'slug' => $p->slug,
            'name' => $p->name,
            'image' => $image ? Storage::disk('public')->url($image->path) : null,
            'image_sm' => app(SmallImage::class)->url($image?->path, SmallImage::CARD),
            'price' => (float) $p->price,
            'final_price' => $flash ? $flash['price'] : $p->effectivePrice(),
            'discount_percent' => $flash && (float) $p->price > 0 ? (int) round((1 - $flash['price'] / (float) $p->price) * 100) : $p->discountPercent(),
            'flash' => $flash,
            'in_stock' => (\App\Support\Branches::onlineStock($p->id, hasVariants: $p->has_variants) ?? $p->totalStock()) > 0, // Multi-branch: শুধু Online গুদাম
            'has_variants' => $p->has_variants,
            // Pre-order (মডিউল preorder): স্টক না থাকলেও কেনা যায়; ships_on = কবে নাগাদ পাঠানো
            'preorder' => \App\Services\Order\PreOrders::info($p),
            // ওজনে বিক্রি (plan.md §১৪.ঙ-ক): দাম প্রতি এককে, ধাপে ধাপে পরিমাণ
            'unit' => $p->unitLabel(),
            'weighed' => $p->isWeighed(),
            'qty_min' => $p->isWeighed() && $p->qty_min ? (float) $p->qty_min : null,
            'qty_step' => $p->isWeighed() && $p->qty_step ? (float) $p->qty_step : null,
            'rating' => isset($p->approved_reviews_avg_rating) ? round((float) $p->approved_reviews_avg_rating, 1) : null,
            'reviews_count' => (int) ($p->approved_reviews_count ?? 0),
            'category' => $p->relationLoaded('category') && $p->category
                ? ['slug' => $p->category->slug, 'name' => $p->category->name]
                : null,
        ];
    }
}
