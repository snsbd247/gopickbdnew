<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** পারচেজ: মোট হিসাব আর "Received" করলে স্টক বাড়ানো + কেনা দাম (cost) আপডেট */
class PurchaseService
{
    public function recalc(Purchase $p): Purchase
    {
        $subtotal = (float) $p->items()->sum('line_total');
        $p->update(['subtotal' => $subtotal, 'total' => $subtotal + (float) $p->other_cost]);

        return $p;
    }

    public function receive(Purchase $p, ?User $by = null): Purchase
    {
        return DB::transaction(function () use ($p, $by) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            if ($p->status === Purchase::RECEIVED || $p->status === Purchase::CANCELLED) {
                throw new RuntimeException("Purchase {$p->purchase_no} is already {$p->status}.");
            }
            if ($p->items()->count() === 0) {
                throw new RuntimeException('Add at least one product before receiving.');
            }
            foreach ($p->items as $item) {
                if ($item->product_variant_id && ProductVariant::whereKey($item->product_variant_id)->exists()) {
                    ProductVariant::whereKey($item->product_variant_id)->increment('stock', $item->qty);
                } elseif ($item->product_id) {
                    Product::whereKey($item->product_id)->increment('stock', $item->qty);
                }
                if ($item->product_id) {
                    Product::whereKey($item->product_id)->update(['cost_price' => $item->unit_cost]);
                }
            }
            $p->update(['status' => Purchase::RECEIVED, 'received_at' => now(), 'received_by' => $by?->id]);

            return $p->fresh();
        });
    }
}
