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

    /**
     * সাপ্লায়ারকে টাকা দেয়া (ফেজ ১০): প্রতিটা পেমেন্ট আলাদা লাইন (supplier_payments), হিসাবে অটো-এন্ট্রি।
     */
    public function pay(Purchase $p, float $amount, ?int $accountId = null, ?string $reference = null, ?User $by = null, ?string $date = null): \App\Models\SupplierPayment
    {
        return DB::transaction(function () use ($p, $amount, $accountId, $reference, $by, $date) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            $amount = round($amount, 2);
            if ($amount <= 0 || $amount > $p->due() + 0.009) {
                throw new RuntimeException('Amount must be between 1 and the due amount ('.number_format($p->due(), 2).').');
            }
            $sp = \App\Models\SupplierPayment::create([
                'supplier_id' => $p->supplier_id, 'purchase_id' => $p->id, 'paid_on' => $date ?? now()->toDateString(),
                'amount' => $amount, 'account_id' => $accountId, 'reference' => $reference, 'created_by' => $by?->id,
            ]);
            $p->update(['paid' => round((float) $p->paid + $amount, 2)]);

            return $sp;
        });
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
