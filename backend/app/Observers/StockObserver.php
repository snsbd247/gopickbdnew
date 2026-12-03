<?php

namespace App\Observers;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\StockService;

/**
 * প্রোডাক্ট ফর্ম, CSV ইমপোর্ট বা ডেমো সিডার সরাসরি `stock` বদলালে — গুদাম আর লেজার মিলিয়ে রাখা (ফেজ ১১)।
 * StockService নিজে মোট বদলালে ($silent) কিছু করে না।
 */
class StockObserver
{
    public function created(Product|ProductVariant $m): void
    {
        $this->sync($m, \App\Support\Qty::of($m->stock), 'opening', 'New product');
    }

    public function updated(Product|ProductVariant $m): void
    {
        if ($m->wasChanged('stock')) {
            $this->sync($m, \App\Support\Qty::of($m->stock - (float) $m->getOriginal('stock')), 'manual', 'Stock edited on product');
        }
    }

    private function sync(Product|ProductVariant $m, float $diff, string $type, string $note): void
    {
        if (abs($diff) < 0.0005 || StockService::$silent > 0) {
            return;
        }
        // ভ্যারিয়েন্টওয়ালা প্রোডাক্টে স্টক থাকে ভ্যারিয়েন্টে — প্রোডাক্টের নিজের ঘর হিসাবে নেই
        if ($m instanceof Product && $m->has_variants) {
            return;
        }
        $s = app(StockService::class);
        [$productId, $variantId] = $m instanceof ProductVariant ? [$m->product_id, $m->id] : [$m->id, null];
        $s->move($productId, $variantId, $s->defaultWarehouse()->id, $diff, $type, null, null, $note, updateTotal: false);
    }
}
