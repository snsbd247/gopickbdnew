<?php

namespace App\Services\Product;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\WarehouseStock;

/**
 * প্রোডাক্টের ডিটেইলস পেজের সারাংশ (মালিকের অনুরোধ 2026-12-21, v1.35.0):
 * এখনকার স্টক (গুদাম/ভ্যারিয়েন্ট ধরে), বিক্রি, কেনা, লাভ, শেষ বিক্রি/কেনার তারিখ।
 */
class ProductHistory
{
    /** বিক্রি ধরা হয় বাতিল/ফেরত বাদে সব অর্ডার */
    public const NOT_SOLD = [Order::CANCELLED, Order::RETURNED];

    public static function soldQuery(Product $p)
    {
        return OrderItem::query()->where('order_items.product_id', $p->id)
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('order_items.order_id', Order::query()->select('orders.id')) // মুছে ফেলা বাদ, Multi-branch-এ বাছাই করা শাখা
            ->whereNotIn('orders.status', self::NOT_SOLD);
    }

    public function summary(Product $p): array
    {
        $sold = fn ($q) => $q->selectRaw('coalesce(sum(order_items.qty),0) as qty, coalesce(sum(order_items.line_total),0) as amount, coalesce(sum(order_items.qty * coalesce(order_items.unit_cost,0)),0) as cost, count(distinct orders.id) as orders')->first();

        $all = $sold(self::soldQuery($p));
        $last30 = $sold(self::soldQuery($p)->where('orders.created_at', '>=', now()->subDays(30)));
        $online = $sold(self::soldQuery($p)->whereNotIn('orders.source', Order::COUNTER_SOURCES));
        $shop = $sold(self::soldQuery($p)->whereIn('orders.source', Order::COUNTER_SOURCES));
        $lastSale = self::soldQuery($p)->max('orders.created_at');

        $bought = PurchaseItem::query()->where('purchase_items.product_id', $p->id)
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereIn('purchase_items.purchase_id', Purchase::query()->select('purchases.id'))
            ->where('purchases.status', Purchase::RECEIVED);
        $purchase = (clone $bought)->selectRaw('coalesce(sum(purchase_items.qty),0) as qty, coalesce(sum(purchase_items.line_total),0) as amount, count(distinct purchases.id) as bills')->first();
        $lastBuy = (clone $bought)->max('purchases.purchase_date');

        // স্টকে থাকা সিরিয়াল: [variant_id|0][warehouse_id] => সংখ্যা (v1.35.1)
        $serials = [];
        if ($p->track_serial && \App\Services\Serial\Serials::on()) {
            foreach ($p->serials()->where('status', \App\Models\ProductSerial::IN_STOCK)
                ->selectRaw('product_variant_id, warehouse_id, COUNT(*) as c')->groupBy('product_variant_id', 'warehouse_id')->get() as $r) {
                $serials[(int) $r->product_variant_id][(int) $r->warehouse_id] = (int) $r->c;
            }
        }

        // এখনকার স্টক: গুদাম ধরে (ভ্যারিয়েন্ট থাকলে আলাদা লাইন)
        $places = app(\App\Services\Inventory\Locations::class)->forProducts([$p->id]);
        $stock = WarehouseStock::query()->with(['warehouse', 'variant'])->where('product_id', $p->id)->where('qty', '!=', 0)
            ->whereIn('warehouse_id', \App\Models\Warehouse::query()->select('warehouses.id'))->get()
            ->map(fn ($w) => [
                'place' => \App\Services\Inventory\Locations::text(\App\Services\Inventory\Locations::pick($places, $p->id, $w->product_variant_id)->where('warehouse_id', $w->warehouse_id)->values()), 'warehouse' => $w->warehouse?->name ?? '—',
                'variant' => $w->variant?->label(),
                'qty' => (float) $w->qty,
                'serials' => $serials[(int) $w->product_variant_id][(int) $w->warehouse_id] ?? 0,
            ])->sortBy([['warehouse', 'asc'], ['variant', 'asc']])->values()->all();
        $onHand = $p->has_variants ? (float) $p->variants()->sum('stock') : (float) $p->stock;

        $soldAmount = (float) $all->amount;
        $soldCost = (float) $all->cost;

        return [
            'on_hand' => $onHand,
            'stock_value' => round($onHand * (float) ($p->cost_price ?? 0), 2),
            'stock' => $stock,
            'serials_in_stock' => array_sum(array_map('array_sum', $serials)),
            'track_serial' => $serials !== [] || ($p->track_serial && \App\Services\Serial\Serials::on()),
            'sold_qty' => (float) $all->qty,
            'sold_amount' => $soldAmount,
            'sold_orders' => (int) $all->orders,
            'sold_30_qty' => (float) $last30->qty,
            'sold_30_amount' => (float) $last30->amount,
            'online_qty' => (float) $online->qty,
            'shop_qty' => (float) $shop->qty,
            'profit' => $soldCost > 0 ? round($soldAmount - $soldCost, 2) : null,
            'last_sale' => $lastSale ? \Illuminate\Support\Carbon::parse($lastSale) : null,
            'bought_qty' => (float) $purchase->qty,
            'bought_amount' => (float) $purchase->amount,
            'bought_bills' => (int) $purchase->bills,
            'avg_cost' => (float) $purchase->qty > 0 ? round((float) $purchase->amount / (float) $purchase->qty, 2) : null,
            'last_buy' => $lastBuy ? \Illuminate\Support\Carbon::parse($lastBuy) : null,
            'movements' => StockMovement::where('product_id', $p->id)->count(),
        ];
    }
}
