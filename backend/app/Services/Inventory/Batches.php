<?php

namespace App\Services\Inventory;

use App\Models\BatchMovement;
use App\Models\ProductBatch;
use App\Models\PurchaseReturn;
use App\Models\ReturnItem;
use App\Models\StockMovement;
use App\Models\WarehouseStock;
use App\Services\Settings\SettingsRepository;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ব্যাচ আর মেয়াদের হিসাব (plan.md §১৪.ঠ-৩)। StockService::move() প্রতিটা নড়াচড়ার পরে এখানে জানায়,
 * তাই বিক্রি, বাতিল, ফেরত, ড্যামেজ, ট্রান্সফার, গণনা — সবকিছুতে ব্যাচের সংখ্যা মেলে।
 *
 * - মাল গেলে: আগে-মেয়াদ-শেষ আগে, কিন্তু মেয়াদ পেরোনো ব্যাচ সবার শেষে (ড্যামেজ/গণনা/সাপ্লায়ার ফেরতে উল্টো: আগে পেরোনোটা)।
 * - মাল ফিরলে: যে ব্যাচ থেকে গিয়েছিল সেখানেই।
 * - ব্যাচ ছাড়া মালও থাকতে পারে (গুদামের মোট − ব্যাচের যোগফল)।
 */
class Batches
{
    /** মেয়াদ পেরোনো মাল বিক্রি আটকাবে কিনা (ডিফল্ট বন্ধ: পুরনো দোকানের আচরণ হঠাৎ বদলায় না) */
    public const BLOCK = 'inventory.block_expired';

    /** যেসব নড়াচড়ায় মেয়াদ পেরোনো ব্যাচ আগে কমে */
    private const OLD_FIRST = ['damage', 'count', 'supplier_return', 'adjustment', 'manual'];

    public static function blocksExpired(): bool
    {
        return (bool) app(SettingsRepository::class)->get(self::BLOCK, false);
    }

    private function q(int $productId, ?int $variantId, ?int $warehouseId = null): Builder
    {
        return ProductBatch::withoutGlobalScopes()->where('product_id', $productId)->where('product_variant_id', $variantId)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId));
    }

    /** StockService::move() থেকে; লেনদেনের (transaction) ভেতরে চলে */
    public function track(StockMovement $m, ?int $batchId = null): void
    {
        if ($m->type === 'purchase' || ! $this->q($m->product_id, $m->product_variant_id)->exists()) {
            return; // পারচেজে ব্যাচ তৈরি করে StockService::receivePurchase
        }
        $m->qty < 0 ? $this->take($m, $batchId) : $this->putBack($m, $batchId);
    }

    private function take(StockMovement $m, ?int $batchId): void
    {
        $need = Qty::of(-$m->qty);
        $today = now()->toDateString();
        $rows = $this->q($m->product_id, $m->product_variant_id, $m->warehouse_id)->where('qty_left', '>', 0)
            ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')->lockForUpdate()->get();
        $old = fn (ProductBatch $b) => $b->expiry_date !== null && $b->expiry_date->toDateString() < $today;

        if ($batchId) {
            $rows = $rows->sortByDesc(fn ($b) => $b->id === $batchId)->values();
        } elseif ($m->type === 'supplier_return' && $m->reference_type === (new PurchaseReturn)->getMorphClass()) {
            $pid = PurchaseReturn::whereKey($m->reference_id)->value('purchase_id');
            $rows = $rows->sortByDesc(fn ($b) => $b->purchase_id !== null && $b->purchase_id === $pid)->values();
        } elseif (! in_array($m->type, self::OLD_FIRST, true)) {
            $loose = max(0, Qty::of($m->stock_after + $need - $rows->sum('qty_left'))); // ব্যাচ ছাড়া মাল
            $need = $this->drain($rows->reject($old), $need, $m);
            $need = Qty::of(max(0, $need - $loose));
            $rows = $rows->filter($old);
        }
        $this->drain($rows, $need, $m);
    }

    private function drain(Collection $rows, float $need, StockMovement $m): float
    {
        foreach ($rows as $b) {
            if ($need <= 0.0005) {
                break;
            }
            $take = Qty::of(min($need, $b->qty_left));
            $this->change($b, -$take, $m);
            $need = Qty::of($need - $take);
        }

        return $need;
    }

    private function putBack(StockMovement $m, ?int $batchId): void
    {
        $left = Qty::of($m->qty);
        if ($batchId && ($b = $this->q($m->product_id, $m->product_variant_id, $m->warehouse_id)->lockForUpdate()->find($batchId))) {
            $this->change($b, $left, $m);

            return;
        }
        if (! $m->reference_id) {
            return; // উৎস জানা নেই → ব্যাচ ছাড়া মাল
        }
        [$type, $id] = [$m->reference_type, $m->reference_id];
        if ($type === (new ReturnItem)->getMorphClass()) { // কাস্টমারের ফেরত → মূল অর্ডার লাইনে কোন ব্যাচ গিয়েছিল
            if (! ($id = ReturnItem::whereKey($id)->value('order_item_id'))) {
                return;
            }
            $type = (new \App\Models\OrderItem)->getMorphClass();
        }
        $earlier = DB::table('batch_movements as bm')->join('stock_movements as sm', 'sm.id', '=', 'bm.stock_movement_id')
            ->where('sm.product_id', $m->product_id)->where('sm.product_variant_id', $m->product_variant_id)->where('sm.id', '!=', $m->id);
        $out = (clone $earlier)->where('sm.reference_type', $type)->where('sm.reference_id', $id)
            ->groupBy('bm.product_batch_id')->selectRaw('bm.product_batch_id as id, sum(bm.qty) as q')->pluck('q', 'id');
        if ($type !== $m->reference_type) { // একই লাইনের আগের আংশিক ফেরতগুলো বাদ
            $ids = ReturnItem::where('order_item_id', $id)->pluck('id');
            $done = (clone $earlier)->where('sm.reference_type', $m->reference_type)->whereIn('sm.reference_id', $ids)
                ->groupBy('bm.product_batch_id')->selectRaw('bm.product_batch_id as id, sum(bm.qty) as q')->pluck('q', 'id');
            $out = $out->map(fn ($q, $k) => $q + ($done[$k] ?? 0));
        }
        foreach (ProductBatch::withoutGlobalScopes()->whereIn('id', $out->keys())->orderByDesc('expiry_date')->orderByDesc('id')->get() as $src) {
            $owed = $this->owed($src, $out, $m);
            $give = Qty::of(min($left, $owed));
            if ($give <= 0.0005) {
                continue;
            }
            $this->change($this->sameBatchIn($src, $m->warehouse_id), $give, $m);
            $left = Qty::of($left - $give);
            if ($left <= 0.0005) {
                break;
            }
        }
    }

    /** এই উৎসে ব্যাচটা থেকে আর কত ফেরা বাকি (অন্য গুদামে ঢোকা যমজ ব্যাচ মিলিয়ে) */
    private function owed(ProductBatch $src, Collection $net, StockMovement $m): float
    {
        $sum = (float) $net[$src->id];
        if ($sum >= 0) {
            return 0;
        }
        if ($src->warehouse_id !== $m->warehouse_id && ($twin = $this->twin($src, $m->warehouse_id)) && ($net[$twin->id] ?? 0) > 0) {
            $sum += (float) $net[$twin->id];
        }

        return max(0, -$sum);
    }

    private function twin(ProductBatch $b, int $warehouseId): ?ProductBatch
    {
        return $this->q($b->product_id, $b->product_variant_id, $warehouseId)->where('batch_no', $b->batch_no)
            ->where('expiry_date', $b->expiry_date?->toDateString())->lockForUpdate()->first();
    }

    /** একই ব্যাচ নম্বর আর মেয়াদের সারি ওই গুদামে; না থাকলে তৈরি (ট্রান্সফারে) */
    private function sameBatchIn(ProductBatch $src, int $warehouseId): ProductBatch
    {
        if ($src->warehouse_id === $warehouseId) {
            return ProductBatch::withoutGlobalScopes()->lockForUpdate()->findOrFail($src->id);
        }

        return $this->twin($src, $warehouseId) ?? ProductBatch::create(['product_id' => $src->product_id, 'product_variant_id' => $src->product_variant_id,
            'warehouse_id' => $warehouseId, 'batch_no' => $src->batch_no, 'expiry_date' => $src->expiry_date, 'qty_received' => 0, 'qty_left' => 0,
            'unit_cost' => $src->unit_cost, 'mrp' => $src->mrp, 'purchase_id' => $src->purchase_id]);
    }

    private function change(ProductBatch $b, float $qty, ?StockMovement $m, ?string $note = null): void
    {
        $b->qty_left = Qty::of($b->qty_left + $qty);
        if ($b->qty_received < $b->qty_left) {
            $b->qty_received = $b->qty_left; // ট্রান্সফারে আসা ব্যাচ
        }
        $b->save();
        BatchMovement::create(['product_batch_id' => $b->id, 'stock_movement_id' => $m?->id, 'qty' => $qty, 'note' => $note, 'created_by' => auth()->id()]);
    }

    /** তাকের আসল সংখ্যা বসানো (মোট স্টক বদলায় না — শুধু কোন ব্যাচে কয়টা) */
    public function correct(ProductBatch $batch, float $qty, ?string $note = null): void
    {
        DB::transaction(function () use ($batch, $qty, $note) {
            $b = ProductBatch::withoutGlobalScopes()->lockForUpdate()->findOrFail($batch->id);
            $qty = Qty::of($qty);
            $stock = Qty::of(WarehouseStock::where(['warehouse_id' => $b->warehouse_id, 'product_id' => $b->product_id, 'vkey' => $b->product_variant_id ?? 0])->value('qty'));
            $others = Qty::of($this->q($b->product_id, $b->product_variant_id, $b->warehouse_id)->whereKeyNot($b->id)->sum('qty_left'));
            if ($qty < 0) {
                throw new RuntimeException('Quantity cannot be negative.');
            }
            if ($qty > $b->qty_left && $others + $qty > $stock + 0.0005) {
                throw new RuntimeException('The batches would add up to '.Qty::fmt($others + $qty).' but this warehouse has '.Qty::fmt($stock).'. Correct the stock first (Stock levels).');
            }
            if (abs($qty - $b->qty_left) >= 0.0005) {
                $this->change($b, Qty::of($qty - $b->qty_left), null, $note ?: 'Corrected by hand');
            }
        });
    }

    /** ওই গুদামগুলোতে মেয়াদ পেরোনো কত আছে (বিক্রি আটকাতে) */
    public function expiredQty(int $productId, ?int $variantId, array $warehouseIds): float
    {
        return Qty::of($this->q($productId, $variantId)->whereIn('warehouse_id', $warehouseIds)->where('qty_left', '>', 0)
            ->where('expiry_date', '<', now()->toDateString())->sum('qty_left'));
    }

    /** ব্যাচের যোগফল গুদামের স্টকের চেয়ে বেশি: [product_id, product_variant_id, warehouse_id]-এর ব্যাচ আইডি */
    public static function mismatched(): \Illuminate\Database\Query\Builder
    {
        return DB::table('product_batches as pb')->where('pb.qty_left', '>', 0)->whereRaw('(select coalesce(sum(b2.qty_left), 0) from product_batches b2 where b2.product_id = pb.product_id
            and b2.warehouse_id = pb.warehouse_id and coalesce(b2.product_variant_id, 0) = coalesce(pb.product_variant_id, 0))
            > coalesce((select ws.qty from warehouse_stocks ws where ws.product_id = pb.product_id and ws.warehouse_id = pb.warehouse_id and ws.vkey = coalesce(pb.product_variant_id, 0)), 0) + 0.0005')->select('pb.id');
    }

    /**
     * অর্ডারের লাইনগুলোতে কোন ব্যাচ গেছে (রসিদ/প্যাকিংয়ে): [order_item_id => [['no'=>, 'expiry'=>Carbon|null, 'qty'=>]]]
     *
     * @return array<int, array<int, array{no:string, expiry:?\Illuminate\Support\Carbon, qty:float}>>
     */
    public function forOrderItems(array $itemIds): array
    {
        $rows = DB::table('batch_movements as bm')->join('stock_movements as sm', 'sm.id', '=', 'bm.stock_movement_id')->join('product_batches as b', 'b.id', '=', 'bm.product_batch_id')
            ->where('sm.reference_type', (new \App\Models\OrderItem)->getMorphClass())->whereIn('sm.reference_id', $itemIds)
            ->groupBy('sm.reference_id', 'b.batch_no', 'b.expiry_date')->havingRaw('sum(bm.qty) < 0')
            ->selectRaw('sm.reference_id as item, b.batch_no, b.expiry_date, sum(bm.qty) as q')->orderBy('b.expiry_date')->get();
        $out = [];
        foreach ($rows as $r) {
            $out[$r->item][] = ['no' => $r->batch_no, 'expiry' => $r->expiry_date ? \Illuminate\Support\Carbon::parse($r->expiry_date) : null, 'qty' => Qty::of(-$r->q)];
        }

        return $out;
    }
}
