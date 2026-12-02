<?php

namespace App\Services\Accounting;

use App\Models\Product;

/**
 * একটা পণ্যের একক কেনা দাম (COGS-এর জন্য)।
 * Product::cost_price — পারচেজ "Received" হলে weighted average দিয়ে আপডেট হয় (ফেজ ১১)।
 */
class CostResolver
{
    public static function unitCost(?int $productId, ?int $variantId = null): ?float
    {
        if (! $productId) {
            return null;
        }
        $p = Product::withTrashed()->whereKey($productId)->first(['cost_price', 'vendor_id']);
        if ($p?->vendor_id) {
            return 0.0; // ভেন্ডরের মাল (ফেজ ১৫) — দোকানের কেনা নয়; ভেন্ডরের ভাগ আলাদা এন্ট্রিতে (Vendors' share of sales)
        }
        $cost = $p?->cost_price;

        return $cost !== null ? round((float) $cost, 2) : null;
    }
}
