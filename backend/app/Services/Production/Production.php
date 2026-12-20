<?php

namespace App\Services\Production;

use App\Models\BomItem;
use App\Models\Product;
use App\Models\ProductionRun;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\CostResolver;
use App\Services\Inventory\StockService;
use App\Support\Modules;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Production / BOM (মডিউল production, v1.29.0 — plan.md §১৪.জ-৭)।
 * - পণ্যের রেসিপি (bom_items): ১টা বানাতে কোন কাঁচামাল কতটুকু।
 * - "Make products": কাঁচামাল গুদাম থেকে বের (stock type production_use), তৈরি পণ্য গুদামে (production)।
 * - খরচ = কাঁচামালের কেনা দাম + মজুরি + অন্য খরচ → তৈরি পণ্যের কেনা দাম (weighted average, পারচেজের মতো)।
 * - হিসাব: কাঁচামাল আর তৈরি পণ্য দুটোই Inventory-তে — শুধু মজুরি/অন্য খরচ Inventory-তে যোগ হয় (ক্যাশ/বিকাশ থেকে, বা Salaries payable)।
 */
class Production
{
    public const MODULE = 'production';

    public function __construct(private StockService $stock) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    /** রেসিপি × পরিমাণ → কাঁচামালের তালিকা (ফর্মে আগে থেকে বসানোর জন্য) */
    public static function materialsFor(int $productId, float $qty): array
    {
        return BomItem::where('product_id', $productId)->orderBy('sort')->orderBy('id')->get()
            ->map(fn (BomItem $b) => ['product_id' => $b->material_id, 'product_variant_id' => $b->material_variant_id, 'qty' => Qty::of($b->qty * max($qty, 0))])
            ->all();
    }

    /**
     * @param  array{product_id:int, product_variant_id?:?int, qty:float, warehouse_id?:?int, materials:array, labour_cost?:float, other_cost?:float, paid_from?:?string, worker?:?string, note?:?string, made_on?:?string}  $d
     */
    public function make(array $d, User $by): ProductionRun
    {
        if (! self::on()) {
            throw new RuntimeException('Production is turned off.');
        }
        $product = Product::with('variants')->find((int) ($d['product_id'] ?? 0));
        if (! $product) {
            throw new RuntimeException('Choose the product to make.');
        }
        $variantId = ! empty($d['product_variant_id']) ? (int) $d['product_variant_id'] : null;
        if ($product->has_variants && ! $product->variants->contains('id', $variantId)) {
            throw new RuntimeException('Choose the size / colour you made.');
        }
        if (! $product->has_variants) {
            $variantId = null;
        }
        $qty = Qty::of((float) ($d['qty'] ?? 0));
        if ($qty <= 0) {
            throw new RuntimeException('Enter how many you made.');
        }
        if (! ($product->sold_by_weight && Qty::looseOn()) && floor($qty) != $qty) {
            throw new RuntimeException('Quantity must be a whole number for this product.');
        }
        $warehouse = ! empty($d['warehouse_id']) ? Warehouse::find((int) $d['warehouse_id']) : $this->stock->defaultWarehouse();
        if (! $warehouse) {
            throw new RuntimeException('Choose the warehouse.');
        }
        $labour = round(max(0, (float) ($d['labour_cost'] ?? 0)), 2);
        $other = round(max(0, (float) ($d['other_cost'] ?? 0)), 2);
        $paidFrom = $labour + $other > 0 ? ($d['paid_from'] ?? 'cash') : null;
        if ($paidFrom !== null && ! array_key_exists($paidFrom, ProductionRun::PAID_FROM)) {
            throw new RuntimeException('Choose how the wages / costs were paid.');
        }

        // কাঁচামাল: একই জিনিস দুবার থাকলে যোগ
        $mats = [];
        foreach ($d['materials'] ?? [] as $m) {
            $mid = (int) ($m['product_id'] ?? 0);
            $mq = Qty::of((float) ($m['qty'] ?? 0));
            if (! $mid || $mq <= 0) {
                continue;
            }
            if ($mid === $product->id) {
                throw new RuntimeException('A product cannot be made from itself.');
            }
            $mv = ! empty($m['product_variant_id']) ? (int) $m['product_variant_id'] : null;
            $key = $mid.'-'.($mv ?? 0);
            $mats[$key] = ['product_id' => $mid, 'product_variant_id' => $mv, 'qty' => Qty::of(($mats[$key]['qty'] ?? 0) + $mq)];
        }
        if (! $mats) {
            throw new RuntimeException('Add the materials used (or set the product\'s recipe).');
        }

        return DB::transaction(function () use ($product, $variantId, $qty, $warehouse, $labour, $other, $paidFrom, $mats, $d, $by) {
            $run = ProductionRun::create([
                'no' => 'PR-'.(((int) ProductionRun::max('id')) + 1001), 'product_id' => $product->id, 'product_variant_id' => $variantId,
                'qty' => $qty, 'warehouse_id' => $warehouse->id, 'labour_cost' => $labour, 'other_cost' => $other, 'paid_from' => $paidFrom,
                'worker' => filled($d['worker'] ?? null) ? mb_substr(trim((string) $d['worker']), 0, 120) : null,
                'note' => filled($d['note'] ?? null) ? mb_substr(trim((string) $d['note']), 0, 255) : null,
                'made_on' => $d['made_on'] ?? now()->toDateString(), 'created_by' => $by->id,
            ]);

            $materialCost = 0.0;
            foreach ($mats as $m) {
                $mp = Product::withTrashed()->with('variants')->find($m['product_id']);
                if (! $mp) {
                    throw new RuntimeException('A material no longer exists.');
                }
                $mv = $m['product_variant_id'];
                if ($mp->has_variants && ! $mp->variants->contains('id', $mv)) {
                    throw new RuntimeException('Choose the size / colour of "'.$mp->name.'".');
                }
                $mv = $mp->has_variants ? $mv : null;
                $name = $mp->name.($mv ? ' ('.ProductVariant::find($mv)?->label().')' : '');
                $has = $this->stock->qtyIn($warehouse->id, $mp->id, $mv);
                if (Qty::of($has - $m['qty']) < 0) {
                    throw new RuntimeException('Not enough "'.$name.'" in '.$warehouse->name.' (has '.Qty::fmt($has).', needs '.Qty::fmt($m['qty']).').');
                }
                $unit = (float) (CostResolver::unitCost($mp->id, $mv) ?? 0);
                $line = round($unit * $m['qty'], 2);
                $materialCost += $line;
                $run->items()->create(['product_id' => $mp->id, 'product_variant_id' => $mv, 'name' => mb_substr($name, 0, 255),
                    'qty' => $m['qty'], 'unit_cost' => $unit, 'line_cost' => $line]);
                $this->stock->move($mp->id, $mv, $warehouse->id, -$m['qty'], 'production_use', $run, $unit, 'Used in '.$run->no);
            }

            $total = round($materialCost + $labour + $other, 2);
            $unitCost = round($total / $qty, 2);
            $run->update(['material_cost' => round($materialCost, 2), 'total_cost' => $total, 'unit_cost' => $unitCost]);

            // তৈরি পণ্যের কেনা দাম: আগের স্টকের সাথে গড় (পারচেজের নিয়ম)
            $before = Qty::of($product->has_variants ? $product->variants->sum('stock') : $product->stock);
            $old = $product->cost_price !== null ? (float) $product->cost_price : null;
            $newCost = $before > 0 && $old !== null ? round(($before * $old + $qty * $unitCost) / ($before + $qty), 2) : $unitCost;
            $this->stock->move($product->id, $variantId, $warehouse->id, $qty, 'production', $run, $unitCost, 'Made in '.$run->no);
            StockService::$silent++;
            try {
                $product->forceFill(['cost_price' => $newCost])->saveQuietly();
            } finally {
                StockService::$silent--;
            }

            app(\App\Services\Accounting\AutoPoster::class)->productionMade($run);

            return $run;
        });
    }
}
