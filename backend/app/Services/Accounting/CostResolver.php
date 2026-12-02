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
        $cost = Product::withTrashed()->whereKey($productId)->value('cost_price');

        return $cost !== null ? round((float) $cost, 2) : null;
    }
}
