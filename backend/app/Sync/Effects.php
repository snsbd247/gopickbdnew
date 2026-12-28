<?php

namespace App\Sync;

use Illuminate\Support\Facades\DB;

/** অন্য নোডের ডেটা বসার পর এই নোডের নিজের হিসাব (স্টক, কাস্টমারের গণনা) */
class Effects
{
    /** স্টক লেজারের নতুন লাইন → গুদামের স্টক আর মোট স্টক (StockService::move-এর মতোই) */
    public static function stockMovement(array $m): void
    {
        $qty = round((float) ($m['qty'] ?? 0), 3);
        $wh = (int) ($m['warehouse_id'] ?? 0);
        $p = (int) ($m['product_id'] ?? 0);
        if (abs($qty) < 0.0005 || ! $wh || ! $p) {
            return;
        }
        $v = ! empty($m['product_variant_id']) ? (int) $m['product_variant_id'] : null;
        $keys = ['warehouse_id' => $wh, 'product_id' => $p, 'vkey' => $v ?? 0];
        $now = now();
        self::purchaseCost($m, $p, $v, $qty);
        if (DB::table('warehouse_stocks')->where($keys)->exists()) {
            DB::table('warehouse_stocks')->where($keys)->update(['qty' => DB::raw('ROUND(qty + '.$qty.', 3)'), 'updated_at' => $now]);
        } else {
            DB::table('warehouse_stocks')->insert($keys + ['product_variant_id' => $v, 'qty' => $qty, 'created_at' => $now, 'updated_at' => $now]);
        }
        if ((bool) ($m['affects_total'] ?? true)) {
            $v
                ? DB::table('product_variants')->where('id', $v)->update(['stock' => DB::raw('stock + '.$qty)])
                : DB::table('products')->where('id', $p)->update(['stock' => DB::raw('stock + '.$qty)]);
        }
    }

    /**
     * মূল সাইটে: শাখার PC-তে কেনা মাল এলে পণ্যের কেনা দাম (weighted average) আর MRP — StockService::receivePurchase-এর মতোই।
     * শাখার PC পণ্য বদলাতে পারে না; এখানকার নতুন দাম সব PC-তে যায়।
     */
    private static function purchaseCost(array $m, int $p, ?int $v, float $qty): void
    {
        if (! Node::isCloud() || ($m['type'] ?? '') !== 'purchase' || $qty <= 0 || ! isset($m['unit_cost'])
            || ! ($row = DB::table('products')->where('id', $p)->first())) {
            return;
        }
        $before = (float) ($row->has_variants ? DB::table('product_variants')->where('product_id', $p)->sum('stock') : $row->stock);
        $cost = (float) $m['unit_cost'];
        $set = ['cost_price' => $before > 0 && $row->cost_price !== null
            ? round(($before * (float) $row->cost_price + $qty * $cost) / ($before + $qty), 2) : round($cost, 2)];
        if (! $v && ! empty($m['reference_id'])) {
            $mrp = (float) DB::table('purchase_items')->where('purchase_id', $m['reference_id'])->where('product_id', $p)->max('mrp');
            $mrp > 0 && $set['price'] = round($mrp, 2);
        }
        DB::table('products')->where('id', $p)->update($set + ['updated_at' => now()]);
        Capture::record('products', [$p], 'u');
    }

    private static function counts(?array $o): array
    {
        if (! $o || ! empty($o['deleted_at'])) {
            return ['total_orders' => 0, 'delivered_orders' => 0, 'returned_orders' => 0, 'cancelled_orders' => 0, 'total_spent' => 0.0];
        }
        $s = $o['status'] ?? null;
        $delivered = in_array($s, ['delivered', 'partial_delivered'], true);

        return [
            'total_orders' => 1,
            'delivered_orders' => $delivered ? 1 : 0,
            'returned_orders' => $s === 'returned' ? 1 : 0,
            'cancelled_orders' => $s === 'cancelled' ? 1 : 0,
            'total_spent' => $delivered ? (float) ($o['total'] ?? 0) : 0.0,
        ];
    }

    /** ক্লাউডে: শাখার অর্ডার এলে/বদলালে কাস্টমারের গণনা (আগের অবস্থা থেকে পার্থক্য — দুবার এলেও একই) */
    public static function customerCounters(?array $old, array $new): void
    {
        $oldC = (int) ($old['customer_id'] ?? 0);
        $newC = (int) ($new['customer_id'] ?? $oldC);
        $a = self::counts($old);
        $b = self::counts(array_merge($old ?? [], $new));
        $apply = function (int $cid, array $delta) {
            $delta = array_filter($delta, fn ($d) => abs($d) > 0.0001);
            if (! $cid || $delta === []) {
                return;
            }
            $set = ['updated_at' => now()];
            foreach ($delta as $col => $d) {
                $set[$col] = DB::raw("GREATEST(0, {$col} + ".($col === 'total_spent' ? round($d, 2) : (int) $d).')');
            }
            DB::table('customers')->where('id', $cid)->update($set);
            Capture::record('customers', [$cid], 'u');
        };
        if ($oldC === $newC) {
            $apply($newC, array_map(fn ($k) => $b[$k] - $a[$k], array_combine(array_keys($a), array_keys($a))));
        } else {
            $apply($oldC, array_map(fn ($x) => -$x, $a));
            $apply($newC, $b);
        }
    }
}
