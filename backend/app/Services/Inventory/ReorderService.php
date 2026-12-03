<?php

namespace App\Services\Inventory;

use App\Filament\Pages\StockLevels;
use App\Models\Product;
use App\Models\Purchase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * কম স্টক → এক ক্লিকে Purchase order (ফেজ ১১)।
 * কত কিনবে: reorder level-এর দ্বিগুণ পর্যন্ত পূরণ (কমপক্ষে ১টা); দাম = এখনকার কেনা দাম।
 */
class ReorderService
{
    public static function suggestQty(int $stock, ?int $reorderLevel): int
    {
        $level = $reorderLevel ?? StockLevels::LOW;

        return max(1, $level * 2 - $stock);
    }

    /** @param Collection<int, Product> $products */
    public static function draftPurchase(Collection $products, int $supplierId): Purchase
    {
        return DB::transaction(function () use ($products, $supplierId) {
            $po = Purchase::create([
                'purchase_no' => Purchase::nextNumber(), 'supplier_id' => $supplierId, 'purchase_date' => now()->toDateString(),
                'status' => Purchase::DRAFT, 'created_by' => auth()->id(),
                'warehouse_id' => app(StockService::class)->defaultWarehouse()->id,
                'note' => 'Created from low stock list',
            ]);
            foreach ($products as $p) {
                $p->loadMissing('variants');
                $rows = $p->has_variants
                    ? $p->variants->map(fn ($v) => [$v->id, \App\Support\Qty::of($v->stock), $p->name.' — '.collect($v->options)->filter()->implode(' / ')])
                    : collect([[null, \App\Support\Qty::of($p->stock), $p->name]]);
                foreach ($rows as [$vid, $stock, $name]) {
                    if ($p->has_variants && $stock > ($p->reorder_level ?? StockLevels::LOW)) {
                        continue; // ভ্যারিয়েন্টে যথেষ্ট আছে
                    }
                    $qty = self::suggestQty($stock, $p->reorder_level);
                    $cost = (float) ($p->cost_price ?? 0);
                    $po->items()->create([
                        'product_id' => $p->id, 'product_variant_id' => $vid, 'description' => mb_substr($name, 0, 255),
                        'qty' => $qty, 'unit_cost' => $cost, 'line_total' => round($qty * $cost, 2),
                    ]);
                }
            }

            return app(PurchaseService::class)->recalc($po);
        });
    }
}
