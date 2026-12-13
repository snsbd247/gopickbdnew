<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\Storage;

/**
 * পুরনো অর্ডারের পণ্যগুলো আবার অর্ডারের জন্য (v1.18.0) — অ্যাডমিনের New Order আর কাস্টমারের "Reorder"।
 * শুধু এখনো বিক্রি হচ্ছে এমন পণ্য/ভ্যারিয়েন্ট; দাম সবসময় এখনকার (অর্ডারের সময় সার্ভারে আবার হিসাব হয়)।
 */
class Reorder
{
    /**
     * @return array{lines: array<int, array{item:\App\Models\OrderItem, product:Product, variant:?ProductVariant, qty:float, in_stock:bool}>, skipped: array<int, string>}
     */
    public function lines(Order $order): array
    {
        $order->loadMissing('items');
        $products = Product::visible()->with('mainImage')->whereIn('id', $order->items->pluck('product_id'))->get()->keyBy('id');
        $lines = [];
        $skipped = [];
        foreach ($order->items as $item) {
            $p = $products->get($item->product_id);
            $variant = $item->product_variant_id ? ProductVariant::where('product_id', $item->product_id)->find($item->product_variant_id) : null;
            if (! $p || ($item->product_variant_id && ! $variant) || ($p->has_variants && ! $variant)) {
                $skipped[] = $item->product_name;

                continue;
            }
            $stock = \App\Support\Branches::onlineStock($p->id, $variant?->id) ?? ($variant ? (float) $variant->stock : $p->totalStock());
            $lines[] = ['item' => $item, 'product' => $p, 'variant' => $variant, 'qty' => (float) $item->qty, 'in_stock' => $stock > 0];
        }

        return ['lines' => $lines, 'skipped' => $skipped];
    }

    /** কাস্টমারের কার্টের জন্য (React CartItem-এর মতো) */
    public function cartItems(Order $order): array
    {
        $r = $this->lines($order);
        $items = [];
        foreach ($r['lines'] as $l) {
            if (! $l['in_stock']) {
                $r['skipped'][] = $l['item']->product_name;

                continue;
            }
            /** @var Product $p */
            $p = $l['product'];
            $image = $p->mainImage;
            $items[] = [
                'productId' => $p->id,
                'variantId' => $l['variant']?->id,
                'slug' => $p->slug,
                'name' => $p->name,
                'image' => $image ? Storage::disk('public')->url($image->path) : null,
                'variantLabel' => $l['variant']?->label() ?: null,
                'price' => $l['variant'] ? $l['variant']->effectivePrice() : $p->effectivePrice(),
                'qty' => $l['qty'],
                'unit' => $p->unitLabel(),
                'weighed' => $p->isWeighed(),
                'step' => $p->isWeighed() && $p->qty_step ? (float) $p->qty_step : null,
                'min' => $p->isWeighed() && $p->qty_min ? (float) $p->qty_min : null,
            ];
        }

        return ['items' => $items, 'skipped' => array_values(array_unique($r['skipped']))];
    }
}
