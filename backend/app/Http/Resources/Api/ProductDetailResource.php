<?php

namespace App\Http\Resources\Api;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** প্রোডাক্ট ডিটেইল পেজের পুরো তথ্য। cost_price কখনো পাঠানো হয় না। */
class ProductDetailResource extends ProductCardResource
{
    public function toArray(Request $request): array
    {
        /** @var Product $p */
        $p = $this->resource;

        return array_merge(parent::toArray($request), [
            'sku' => $p->sku,
            'short_description' => $p->short_description,
            'description' => \App\Support\SafeHtml::clean($p->description),
            'stock' => \App\Support\Branches::onlineStock($p->id) ?? $p->totalStock(),
            'require_advance' => $p->require_advance,
            'brand' => $p->brand ? ['name' => $p->brand->name, 'slug' => $p->brand->slug] : null,
            // মাল্টি-ভেন্ডর (ফেজ ১৫): "Sold by" — শুধু ভেন্ডরের প্রোডাক্টে
            'sold_by' => $p->vendor_id && $p->vendor ? ['name' => $p->vendor->shop_name, 'slug' => $p->vendor->slug] : null,
            'images' => $p->images->map(fn ($img) => [
                'url' => Storage::disk('public')->url($img->path),
                'alt' => $img->alt ?: $p->name,
            ])->values(),
            'variants' => $p->has_variants ? $p->variants->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'options' => $v->options,
                'label' => $v->label(),
                'price' => $v->price !== null ? (float) $v->price : (float) $p->price,
                'final_price' => $v->effectivePrice(),
                'in_stock' => (\App\Support\Branches::onlineStock($p->id, $v->id) ?? $v->stock) > 0,
            ])->values() : [],
            'seo' => [
                'title' => $p->seo_title ?: $p->name,
                'description' => $p->seo_description ?: strip_tags((string) $p->short_description),
            ],
        ]);
    }
}
