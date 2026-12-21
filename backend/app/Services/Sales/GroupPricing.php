<?php

namespace App\Services\Sales;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductGroupPrice;
use App\Models\ProductVariant;
use App\Support\Phone;

/**
 * কাস্টমার গ্রুপ ধরে দাম (v1.37.0) — শুধু দোকানের বিক্রি (New sale + POS), অনলাইন স্টোরে নয়।
 * ক্রম: ১) প্রোডাক্ট/ভ্যারিয়েন্টে গ্রুপের নির্দিষ্ট দাম → ২) গ্রুপের নিয়ম (Wholesale / X% কম) → ৩) সাধারণ দাম।
 * দাম সবসময় সার্ভারে (PriceCalculator) হিসাব হয়।
 */
class GroupPricing
{
    private array $groups = [];

    /** ফোন থেকে কাস্টমারের গ্রুপ (নতুন কাস্টমার হলে ফর্মে বাছাই করা গ্রুপ) */
    public static function groupFor(?string $phone, ?int $chosen = null): ?CustomerGroup
    {
        // আগে থেকে থাকা কাস্টমার: তার গ্রুপ; নতুন কাস্টমার: ফর্মে বাছাই করা, না হলে ডিফল্ট গ্রুপ
        $p = Phone::normalize((string) $phone);
        $c = $p ? Customer::where('phone', $p)->first(['id', 'customer_group_id']) : null;
        $id = $c ? $c->customer_group_id : ($chosen ?: CustomerGroup::defaultId());
        if (! $id) {
            return null;
        }

        return CustomerGroup::find($id);
    }

    /** null = গ্রুপের আলাদা দাম নেই (সাধারণ দাম) */
    public function unitPrice(CustomerGroup $g, Product $product, ?ProductVariant $variant, float $retail): ?float
    {
        $fixed = ProductGroupPrice::where('product_id', $product->id)->where('customer_group_id', $g->id)
            ->whereIn('vkey', array_values(array_unique([(int) ($variant?->id ?? 0), 0])))
            ->orderByDesc('vkey')->value('price');
        if ($fixed !== null) {
            return round((float) $fixed, 2);
        }

        return match ($g->price_basis) {
            'wholesale' => (float) ($variant?->wholesale_price ?? 0) > 0 ? round((float) $variant->wholesale_price, 2)
                : ((float) ($product->wholesale_price ?? 0) > 0 ? round((float) $product->wholesale_price, 2) : null),
            'discount' => (float) $g->discount_percent > 0 ? round($retail * (1 - min(100, (float) $g->discount_percent) / 100), 2) : null,
            default => null,
        };
    }
}
