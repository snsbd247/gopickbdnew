<?php

namespace App\Http\Resources\Api;

use App\Models\Product;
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

        return [
            'id' => $p->id,
            'slug' => $p->slug,
            'name' => $p->name,
            'image' => $image ? Storage::disk('public')->url($image->path) : null,
            'price' => (float) $p->price,
            'final_price' => $p->effectivePrice(),
            'discount_percent' => $p->discountPercent(),
            'in_stock' => $p->totalStock() > 0,
            'has_variants' => $p->has_variants,
            'rating' => isset($p->approved_reviews_avg_rating) ? round((float) $p->approved_reviews_avg_rating, 1) : null,
            'reviews_count' => (int) ($p->approved_reviews_count ?? 0),
            'category' => $p->relationLoaded('category') && $p->category
                ? ['slug' => $p->category->slug, 'name' => $p->category->name]
                : null,
        ];
    }
}
