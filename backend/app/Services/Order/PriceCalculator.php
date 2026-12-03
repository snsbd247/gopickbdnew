<?php

namespace App\Services\Order;

use App\Models\Coupon;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;

/**
 * কার্ট/চেকআউটের সব হিসাব — একমাত্র জায়গা যেখানে দাম ঠিক হয়।
 * ক্লায়েন্টের পাঠানো দাম কখনো ব্যবহার হয় না; শুধু product_id, variant_id, qty।
 */
class PriceCalculator
{
    public const MAX_QTY_PER_LINE = 20;

    /**
     * @param  array<int, array{product_id:int, variant_id?:int|null, qty:int}>  $items
     * @param  bool  $lock  চেকআউটের transaction-এর ভেতরে true (স্টক row lock)
     * @param  array<string, array{unit_price:float, line_total?:float}>  $overrides
     *         সার্ভার-সাইড দাম (ল্যান্ডিং পেজের অফার/প্যাকেজ), key "{product_id}-{variant_id|0}"।
     *         কখনো ক্লায়েন্টের ইনপুট থেকে আসবে না।
     * @param  bool  $freeDelivery  ল্যান্ডিং পেজের ফ্রি ডেলিভারি অফার
     */
    public function quote(array $items, ?int $zoneId, ?string $couponCode = null, ?string $phone = null, bool $lock = false, array $overrides = [], bool $freeDelivery = false,
        int $maxQty = self::MAX_QTY_PER_LINE, float $extraDiscount = 0): array
    {
        $items = $this->mergeDuplicates($items);
        $productIds = array_unique(array_column($items, 'product_id'));
        $variantIds = array_filter(array_unique(array_map(fn ($i) => $i['variant_id'] ?? null, $items)));

        $pq = Product::query()->visible()->with('mainImage')->whereIn('id', $productIds);
        $vq = ProductVariant::query()->whereIn('id', $variantIds ?: [0]);
        if ($lock) {
            $pq->lockForUpdate();
            $vq->lockForUpdate();
        }
        /** @var Collection<int, Product> $products */
        $products = $pq->get()->keyBy('id');
        /** @var Collection<int, ProductVariant> $variants */
        $variants = $vq->get()->keyBy('id');

        $lines = [];
        $errors = [];
        $subtotal = 0.0;
        $requireAdvance = false;

        foreach ($items as $k => $item) {
            $product = $products->get($item['product_id']);
            $qty = max(1, min($maxQty, (int) $item['qty']));
            $variantId = $item['variant_id'] ?? null;

            if (! $product) {
                $errors["items.$k"] = __('checkout.product_unavailable');
                $lines[] = ['product_id' => $item['product_id'], 'variant_id' => $variantId, 'available' => false, 'qty' => $qty];

                continue;
            }

            $variant = null;
            if ($product->has_variants) {
                $variant = $variantId ? $variants->get($variantId) : null;
                if (! $variant || $variant->product_id !== $product->id) {
                    $errors["items.$k"] = __('checkout.choose_variant', ['name' => $product->name]);
                    $lines[] = ['product_id' => $product->id, 'variant_id' => $variantId, 'available' => false, 'qty' => $qty, 'name' => $product->name];

                    continue;
                }
                $variant->setRelation('product', $product);
            }

            $stock = $variant ? (int) $variant->stock : (int) $product->stock;
            $unit = $variant ? $variant->effectivePrice() : $product->effectivePrice();
            $lineTotal = round($unit * $qty, 2);
            $ov = $overrides[$product->id.'-'.($variant?->id ?? 0)] ?? null;
            if ($ov) {
                $unit = (float) $ov['unit_price'];
                $lineTotal = round((float) ($ov['line_total'] ?? $unit * $qty), 2);
            }

            if ($stock < $qty) {
                $errors["items.$k"] = $stock > 0
                    ? __('checkout.only_left', ['name' => $product->name, 'n' => $stock])
                    : __('checkout.out_of_stock', ['name' => $product->name]);
            }

            $requireAdvance = $requireAdvance || $product->require_advance;
            $subtotal += $lineTotal;
            $lines[] = [
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $variant?->sku ?: $product->sku,
                'variant_label' => $variant ? collect($variant->options)->filter()->implode(' / ') : null,
                'image' => $product->mainImage ? \Storage::disk('public')->url($product->mainImage->path) : null,
                'unit_price' => $unit,
                'qty' => $qty,
                'line_total' => $lineTotal,
                'stock' => $stock,
                'available' => $stock >= $qty,
            ];
        }

        $subtotal = round($subtotal, 2);

        $zone = $zoneId ? DeliveryZone::active()->find($zoneId) : null;
        $delivery = $zone && ! $freeDelivery ? $zone->chargeFor($subtotal) : 0.0;

        [$coupon, $discount, $couponMessage] = $this->applyCoupon($couponCode, $subtotal, $phone);
        // POS: ক্যাশিয়ারের দেয়া ছাড় (সার্ভারে সীমা যাচাই হয় PosService-এ)
        $discount = round(min($subtotal, $discount + max(0, $extraDiscount)), 2);
        if ($couponCode && ! $coupon) {
            $errors['coupon'] = $couponMessage;
        }

        // VAT (ফেজ ১০): দাম VAT-সহ হলে মোট বদলায় না, নইলে যোগ হয়
        [$vat, $vatInclusive] = app(\App\Services\Accounting\Vat::class)->on(max(0, $subtotal - $discount));
        $total = round(max(0, $subtotal - $discount) + $delivery + ($vatInclusive ? 0 : $vat), 2);

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'delivery_charge' => $delivery,
            'discount' => $discount,
            'vat' => $vat,
            'vat_inclusive' => $vatInclusive,
            'total' => $total,
            'zone' => $zone,
            'coupon' => $coupon,
            'coupon_message' => $couponMessage,
            'require_advance' => $requireAdvance,
            'errors' => $errors,
        ];
    }

    /** একই প্রোডাক্ট+ভ্যারিয়েন্ট দুবার এলে এক লাইনে যোগ */
    private function mergeDuplicates(array $items): array
    {
        $merged = [];
        foreach ($items as $i) {
            $key = (int) $i['product_id'].'-'.(int) ($i['variant_id'] ?? 0);
            if (isset($merged[$key])) {
                $merged[$key]['qty'] += (int) $i['qty'];
            } else {
                $merged[$key] = ['product_id' => (int) $i['product_id'], 'variant_id' => isset($i['variant_id']) ? (int) $i['variant_id'] : null, 'qty' => (int) $i['qty']];
            }
        }

        return array_values($merged);
    }

    /** @return array{0: ?Coupon, 1: float, 2: ?string} */
    private function applyCoupon(?string $code, float $subtotal, ?string $phone): array
    {
        $code = $code ? mb_strtoupper(trim($code)) : null;
        if (! $code) {
            return [null, 0.0, null];
        }

        $c = Coupon::where('code', $code)->first();
        $now = now();

        $invalid = match (true) {
            ! $c || ! $c->is_active => __('checkout.coupon_invalid'),
            $c->starts_at && $c->starts_at->isAfter($now) => __('checkout.coupon_invalid'),
            $c->ends_at && $c->ends_at->isBefore($now) => __('checkout.coupon_expired'),
            $c->usage_limit !== null && $c->used_count >= $c->usage_limit => __('checkout.coupon_used_up'),
            $subtotal < (float) $c->min_order => __('checkout.coupon_min_order', ['amount' => number_format((float) $c->min_order)]),
            default => null,
        };

        if (! $invalid && $c->per_customer_limit && $phone) {
            $used = Order::where('coupon_id', $c->id)->where('phone', $phone)
                ->where('status', '!=', Order::CANCELLED)->count();
            if ($used >= $c->per_customer_limit) {
                $invalid = __('checkout.coupon_used_up');
            }
        }

        if ($invalid) {
            return [null, 0.0, $invalid];
        }

        return [$c, $c->discountFor($subtotal), null];
    }
}
