<?php

namespace App\Services\Inventory;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * স্টকের সব নড়াচড়া এখান দিয়ে (ফেজ ১১)।
 * - products.stock / product_variants.stock = সব গুদামের মোট (স্টোরফ্রন্ট এটাই দেখে)।
 * - warehouse_stocks = গুদাম-অনুযায়ী ভাগ; stock_movements = লেজার (প্রতিটা নড়াচড়া)।
 * - প্রোডাক্ট ফর্ম/CSV থেকে সরাসরি স্টক বদলালে StockObserver এখানে "manual" লাইন লেখে।
 */
class StockService
{
    /** >0 থাকলে StockObserver চুপ (এই সার্ভিস নিজেই মোট বদলাচ্ছে) */
    public static int $silent = 0;

    public function defaultWarehouse(): Warehouse
    {
        // সব শাখা মিলিয়ে (শাখার স্টাফের ফিল্টার এখানে খাটে না): ডিফল্ট = অনলাইনের গুদাম, Head office-এর
        $w = Warehouse::withoutGlobalScope('branch');

        return $w->clone()->where('is_default', true)->where('is_active', true)->first()
            ?? $w->clone()->where('is_active', true)->orderBy('id')->first()
            ?? Warehouse::create(['name' => 'Main warehouse', 'code' => 'MAIN', 'is_default' => true, 'branch_id' => \App\Support\Branches::headOfficeId()]);
    }

    /** এখন যে শাখায় কাজ হচ্ছে তার গুদাম (শাখার PC / শাখার স্টাফ → নিজের দোকান; একক দোকান → মূল গুদাম)। ফর্মে গুদাম বাছা না থাকলে এটাই */
    public function currentWarehouse(): Warehouse
    {
        return \App\Support\Branches::enabled() || \App\Sync\Node::isLocal() ? $this->branchWarehouse(\App\Support\Branches::currentId()) : $this->defaultWarehouse();
    }

    /** শাখার প্রথম গুদাম (Head office = অনলাইনের গুদাম) */
    public function branchWarehouse(int $branchId): Warehouse
    {
        $ho = \App\Support\Branches::headOfficeId();
        if ($branchId === $ho) {
            $d = $this->defaultWarehouse();
            if ((int) $d->branch_id === $ho) {
                return $d;
            }
        }

        return Warehouse::withoutGlobalScope('branch')->where('branch_id', $branchId)->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first()
            ?? $this->defaultWarehouse();
    }

    /**
     * এক গুদামে +/− পরিমাণ, লেজারে লাইন, আর (চাইলে) মোট স্টক।
     */
    public function move(int $productId, ?int $variantId, int $warehouseId, float $qty, string $type, ?Model $ref = null,
        ?float $cost = null, ?string $note = null, bool $updateTotal = true, ?int $batchId = null): ?StockMovement
    {
        $qty = Qty::of($qty); // ওজনের পণ্যে দশমিক (plan.md §১৪.ঙ-ক)
        if (abs($qty) < 0.0005) {
            return null;
        }

        return DB::transaction(function () use ($productId, $variantId, $warehouseId, $qty, $type, $ref, $cost, $note, $updateTotal, $batchId) {
            $keys = ['warehouse_id' => $warehouseId, 'product_id' => $productId, 'vkey' => $variantId ?? 0];
            WarehouseStock::firstOrCreate($keys, ['product_variant_id' => $variantId, 'qty' => 0]);
            $row = WarehouseStock::where($keys)->lockForUpdate()->first();
            $row->qty = Qty::of($row->qty + $qty);
            $row->save();

            if ($updateTotal) {
                self::$silent++;
                try {
                    $variantId
                        ? ProductVariant::whereKey($variantId)->increment('stock', $qty)
                        : Product::withTrashed()->whereKey($productId)->increment('stock', $qty);
                } finally {
                    self::$silent--;
                }
            }

            $m = StockMovement::create([
                'product_id' => $productId, 'product_variant_id' => $variantId, 'warehouse_id' => $warehouseId,
                'qty' => $qty, 'affects_total' => $updateTotal, 'stock_after' => $row->qty, 'type' => $type,
                'reference_type' => $ref?->getMorphClass(), 'reference_id' => $ref?->getKey(),
                'unit_cost' => $cost ?? $this->cost($productId), 'note' => $note ? mb_substr($note, 0, 255) : null,
                'created_by' => auth()->id(),
            ]);
            app(Batches::class)->track($m, $batchId); // কোন ব্যাচ থেকে গেল / কোথায় ফিরল

            return $m;
        });
    }

    public function cost(int $productId): ?float
    {
        $c = Product::withTrashed()->whereKey($productId)->value('cost_price');

        return $c !== null ? (float) $c : null;
    }

    public function qtyIn(int $warehouseId, int $productId, ?int $variantId = null): float
    {
        return Qty::of(WarehouseStock::where(['warehouse_id' => $warehouseId, 'product_id' => $productId, 'vkey' => $variantId ?? 0])->value('qty'));
    }

    /** বিক্রি করা যায় এমন পরিমাণ (মেয়াদ পেরোনো বিক্রি বন্ধ থাকলে সেগুলো বাদ) */
    public function sellableIn(int $warehouseId, int $productId, ?int $variantId = null): float
    {
        $qty = $this->qtyIn($warehouseId, $productId, $variantId);

        return Batches::blocksExpired() ? max(0, Qty::of($qty - app(Batches::class)->expiredQty($productId, $variantId, [$warehouseId]))) : $qty;
    }

    /** অর্ডারের মাল: আগে ডিফল্ট গুদাম, তারপর যেখানে আছে; ব্যাচ থাকলে আগে-মেয়াদ-শেষ আগে (FEFO) */
    /**
     * @param  bool  $strict  গুদামে যথেষ্ট না থাকলে ঋণাত্মক না করে অর্ডার বাতিল (চেকআউট, Multi-branch চালু থাকলে —
     *                        দাম/স্টক যাচাই গুদামের স্টকে হয়েছে, তাই ঘাটতি মানে মাঝখানে অন্য অর্ডার নিয়ে গেছে)
     */
    public function sellOrder(Order $o, bool $strict = false): void
    {
        // POS: কাউন্টারের দোকান আগে; অনলাইন: ডিফল্ট গুদাম আগে
        $default = ($o->warehouse_id ? Warehouse::withoutGlobalScope('branch')->find($o->warehouse_id) : null) ?? $this->defaultWarehouse();
        // Multi-branch: শুধু অর্ডারের শাখার গুদাম (অনলাইন অর্ডার শুধু Online গুদাম) — অন্য শাখার স্টক কখনো ছোঁয় না
        $only = \App\Support\Branches::enabled()
            ? (in_array($o->source, \App\Support\Branches::ONLINE_SOURCES, true) ? [$default->id] : array_unique(array_merge([$default->id], \App\Support\Branches::warehouseIds((int) ($o->branch_id ?: $default->branch_id)))))
            : null;
        foreach ($o->items as $item) {
            if (! $item->product_id) {
                continue;
            }
            $left = Qty::of($item->qty);
            // lock-সহ পড়া: সর্বশেষ পরিমাণ (পুরনো পড়া qty থেকে বেশি কাটলে গুদাম ঋণাত্মক হতো)
            $rows = WarehouseStock::where('product_id', $item->product_id)->where('vkey', $item->product_variant_id ?? 0)->where('qty', '>', 0)
                ->when($only !== null, fn ($q) => $q->whereIn('warehouse_id', $only))
                ->lockForUpdate()->get()->sortByDesc(fn ($r) => [$r->warehouse_id === $default->id ? 1 : 0, $r->qty]);
            if ($strict && Qty::of($rows->sum('qty')) + 0.0005 < $left) {
                throw new \App\Services\Order\CheckoutException('items', __('checkout.out_of_stock', ['name' => $item->product_name]));
            }
            if (Batches::blocksExpired() && $rows->isNotEmpty()) { // মেয়াদ পেরোনো মাল বাদ দিয়ে যথেষ্ট আছে কিনা
                $dead = app(Batches::class)->expiredQty($item->product_id, $item->product_variant_id, $rows->pluck('warehouse_id')->all());
                if ($dead > 0 && Qty::of($rows->sum('qty') - $dead) + 0.0005 < $left) {
                    throw new \App\Services\Order\CheckoutException('items', __('checkout.expired_stock', ['name' => $item->product_name, 'qty' => Qty::fmt(max(0, Qty::of($rows->sum('qty') - $dead)))]));
                }
            }
            foreach ($rows as $r) {
                if ($left <= 0.0005) {
                    break;
                }
                $take = Qty::of(min($left, $r->qty));
                $this->move($item->product_id, $item->product_variant_id, $r->warehouse_id, -$take, 'sale', $item, $item->unit_cost !== null ? (float) $item->unit_cost : null, 'Order '.$o->order_no);
                $left = Qty::of($left - $take);
            }
            if ($left > 0.0005) { // কোনো গুদামে যথেষ্ট নেই (মোট স্টক আগে থেকেই ঠিক নেই) — ডিফল্ট থেকে ঋণাত্মক
                $this->move($item->product_id, $item->product_variant_id, $default->id, -$left, 'sale', $item, null, 'Order '.$o->order_no);
            }
        }
    }

    /** ক্যানসেল/রিটার্ন: যে গুদাম থেকে গিয়েছিল সেখানেই ফেরত */
    public function unsellOrder(Order $o, string $type = 'sale_cancel'): void
    {
        app(\App\Services\Serial\Serials::class)->releaseOrder($o); // সিরিয়াল আবার স্টকে
        foreach ($o->items as $item) {
            if (! $item->product_id) {
                continue;
            }
            $sold = StockMovement::where('reference_type', $item->getMorphClass())->where('reference_id', $item->id)->where('type', 'sale')->get();
            if ($sold->isEmpty()) {
                $this->move($item->product_id, $item->product_variant_id, $this->defaultWarehouse()->id, Qty::of($item->qty), $type, $item, null, 'Order '.$o->order_no);
                continue;
            }
            foreach ($sold as $m) {
                $this->move($item->product_id, $item->product_variant_id, $m->warehouse_id, -$m->qty, $type, $item, $m->unit_cost !== null ? (float) $m->unit_cost : null, 'Order '.$o->order_no);
            }
        }
    }

    /** পারচেজ Received: গুদামে ঢোকে, ব্যাচ (থাকলে), আর কেনা দাম = weighted average (অন্য খরচ ভাগ করে) */
    public function receivePurchase(Purchase $p): void
    {
        $whId = $p->warehouse_id ?: ($p->branch_id ? $this->branchWarehouse((int) $p->branch_id) : $this->currentWarehouse())->id;
        if (! $p->warehouse_id) {
            $p->forceFill(['warehouse_id' => $whId])->saveQuietly(); // কোথায় ঢুকল লেখা থাকে (পরে সাপ্লায়ারকে ফেরত একই গুদাম থেকে)
        }
        $factor = (float) $p->subtotal > 0 ? (float) $p->total / (float) $p->subtotal : 1.0; // ভাড়া/লেবার ভাগ
        foreach ($p->items as $item) {
            if (! $item->product_id) {
                continue;
            }
            $product = Product::withTrashed()->with('variants')->find($item->product_id);
            if (! $product) {
                continue;
            }
            $landed = round($item->eachCost() * $factor, 2);
            $before = Qty::of($product->has_variants ? $product->variants->sum('stock') : $product->stock);
            $oldCost = $product->cost_price !== null ? (float) $product->cost_price : null;
            $newCost = $before > 0 && $oldCost !== null
                ? round(($before * $oldCost + $item->qty * $landed) / ($before + $item->qty), 2)
                : $landed;

            $variantId = $item->product_variant_id && ProductVariant::whereKey($item->product_variant_id)->exists() ? $item->product_variant_id : null;
            $this->move($product->id, $variantId, $whId, Qty::of($item->qty), 'purchase', $p, $landed, 'Purchase '.$p->purchase_no);
            app(\App\Services\Serial\Serials::class)->receiveItem($p, $item, $variantId, $whId, $landed); // সিরিয়াল (মডিউল serials)
            if (! \App\Sync\Node::isLocal()) { // শাখার PC পণ্যের দাম বদলায় না: মূল সাইট মাল আসার খবর পেয়ে হিসাব করে (Sync\Effects)
                self::$silent++;
                try {
                    // তালিকার দাম নতুন ব্যাচের MRP ধরে চলে (POS-এ প্রতিটা ব্যাচ নিজের MRP-তে)
                    $product->forceFill(['cost_price' => $newCost] + ($item->mrp && ! $variantId ? ['price' => round($item->mrp, 2)] : []))->saveQuietly();
                } finally {
                    self::$silent--;
                }
            }
            if ($item->batch_no || $item->expiry_date) {
                ProductBatch::create([
                    'product_id' => $product->id, 'product_variant_id' => $variantId, 'warehouse_id' => $whId,
                    'batch_no' => $item->batch_no ?: 'PO-'.$p->purchase_no, 'expiry_date' => $item->expiry_date,
                    'qty_received' => $item->qty, 'qty_left' => $item->qty, 'unit_cost' => $landed, 'mrp' => $item->mrp, 'purchase_id' => $p->id,
                ]);
            }
        }
    }

    /** হাতে যোগ/বাদ (Stock levels → Adjust) */
    public function adjust(int $productId, ?int $variantId, int $warehouseId, float $change, ?string $note = null, string $type = 'adjustment', ?Model $ref = null, ?int $batchId = null): ?StockMovement
    {
        if ($change < 0 && Qty::of($this->qtyIn($warehouseId, $productId, $variantId) + $change) < 0) {
            throw new RuntimeException('Not enough stock in this warehouse (has '.Qty::fmt($this->qtyIn($warehouseId, $productId, $variantId)).').');
        }

        return $this->move($productId, $variantId, $warehouseId, $change, $type, $ref, null, $note, true, $batchId);
    }

    /**
     * শাখা থেকে শাখায় ধাপ ১ (Multi-branch): মাল পাঠানো গুদাম থেকে বের হয়, "পথে" থাকে (মোট স্টক বদলায় না)।
     */
    public function sendTransfer(StockTransfer $t): StockTransfer
    {
        $t->assertHere((int) $t->from_warehouse_id);

        return DB::transaction(function () use ($t) {
            $t = StockTransfer::withoutGlobalScope('branch')->with('items')->lockForUpdate()->findOrFail($t->id);
            if ($t->status !== 'draft') {
                throw new RuntimeException('This transfer is already '.(StockTransfer::STATUSES[$t->status] ?? $t->status).'.');
            }
            $this->checkTransfer($t);
            app(\App\Services\Serial\Serials::class)->checkTransfer($t);
            foreach ($t->items as $i) {
                $this->move($i->product_id, $i->product_variant_id, $t->from_warehouse_id, -$i->qty, 'transfer_out', $t, null, $t->transfer_no.' (sent)', false);
            }
            app(\App\Services\Serial\Serials::class)->moveTransfer($t, 'send');
            $t->update(['status' => 'in_transit', 'sent_at' => now()]);

            return $t;
        });
    }

    /** ধাপ ২: পাওয়া শাখা মাল বুঝে নেয় → নিজের গুদামে ঢোকে */
    public function receiveTransfer(StockTransfer $t, ?int $by = null): StockTransfer
    {
        $t->assertHere((int) $t->to_warehouse_id);

        return DB::transaction(function () use ($t, $by) {
            $t = StockTransfer::withoutGlobalScope('branch')->with('items')->lockForUpdate()->findOrFail($t->id);
            if ($t->status !== 'in_transit') {
                throw new RuntimeException('Only a transfer on the way can be received.');
            }
            foreach ($t->items as $i) {
                $this->move($i->product_id, $i->product_variant_id, $t->to_warehouse_id, $i->qty, 'transfer_in', $t, null, $t->transfer_no.' (received)', false);
            }
            app(\App\Services\Serial\Serials::class)->moveTransfer($t, 'receive');
            $t->update(['status' => 'completed', 'completed_at' => now(), 'received_by' => $by ?? auth()->id()]);

            return $t;
        });
    }

    /**
     * পথে থাকা ট্রান্সফার বাতিল: মাল (আর সিরিয়াল) পাঠানো গুদামে ফেরত — মাল হারায় না।
     * Draft বাতিলে স্টক নড়ে না, শুধু স্ট্যাটাস।
     */
    public function cancelTransfer(StockTransfer $t): StockTransfer
    {
        return DB::transaction(function () use ($t) {
            $t = StockTransfer::withoutGlobalScope('branch')->with('items')->lockForUpdate()->findOrFail($t->id);
            if ($t->status === 'draft') {
                $t->update(['status' => 'cancelled']);

                return $t;
            }
            if ($t->status !== 'in_transit') {
                throw new RuntimeException('Only a draft or on-the-way transfer can be cancelled.');
            }
            $t->assertCanCallBack();
            foreach ($t->items as $i) {
                $this->move($i->product_id, $i->product_variant_id, $t->from_warehouse_id, $i->qty, 'transfer_in', $t, null, $t->transfer_no.' (cancelled, back to sender)', false);
            }
            app(\App\Services\Serial\Serials::class)->moveTransfer($t, 'return');
            $t->update(['status' => 'cancelled']);

            return $t;
        });
    }

    private function checkTransfer(StockTransfer $t): void
    {
        if ($t->from_warehouse_id === $t->to_warehouse_id) {
            throw new RuntimeException('Choose two different warehouses.');
        }
        if ($t->items->isEmpty()) {
            throw new RuntimeException('Add at least one product.');
        }
        foreach ($t->items as $i) {
            $has = $this->qtyIn($t->from_warehouse_id, $i->product_id, $i->product_variant_id);
            if ($has + 0.0005 < $i->qty) {
                throw new RuntimeException(($i->product?->name ?? 'Product').': only '.Qty::fmt($has).' in the sending warehouse.');
            }
        }
    }

    public function completeTransfer(StockTransfer $t): StockTransfer
    {
        if ($t->betweenBranches()) {
            throw new RuntimeException('Between branches: Send first, then the other branch receives it.');
        }

        return DB::transaction(function () use ($t) {
            $t = StockTransfer::withoutGlobalScope('branch')->with('items')->lockForUpdate()->findOrFail($t->id);
            if ($t->status !== 'draft') {
                throw new RuntimeException('This transfer is already '.$t->status.'.');
            }
            if ($t->from_warehouse_id === $t->to_warehouse_id) {
                throw new RuntimeException('Choose two different warehouses.');
            }
            if ($t->items->isEmpty()) {
                throw new RuntimeException('Add at least one product.');
            }
            app(\App\Services\Serial\Serials::class)->checkTransfer($t);
            foreach ($t->items as $i) {
                $has = $this->qtyIn($t->from_warehouse_id, $i->product_id, $i->product_variant_id);
                if ($has + 0.0005 < $i->qty) {
                    throw new RuntimeException(($i->product?->name ?? 'Product').': only '.Qty::fmt($has).' in the sending warehouse.');
                }
                $this->move($i->product_id, $i->product_variant_id, $t->from_warehouse_id, -$i->qty, 'transfer_out', $t, null, $t->transfer_no, false);
                $this->move($i->product_id, $i->product_variant_id, $t->to_warehouse_id, $i->qty, 'transfer_in', $t, null, $t->transfer_no, false);
            }
            app(\App\Services\Serial\Serials::class)->moveTransfer($t, 'complete');
            $t->update(['status' => 'completed', 'completed_at' => now()]);

            return $t;
        });
    }

    /** গণনার পরিমাণ লোড: গুদামে যা আছে তার তালিকা (গণনার শুরুতে) */
    public function loadCountItems(StockCount $c): void
    {
        $c->items()->delete();
        $rows = WarehouseStock::where('warehouse_id', $c->warehouse_id)->whereHas('product', fn ($q) => $q->whereNull('deleted_at'))->get();
        // যে পণ্যের এই গুদামে লাইন নেই, সেগুলোও (০ হিসেবে) — চালু প্রোডাক্ট
        foreach ($rows as $r) {
            $c->items()->create(['product_id' => $r->product_id, 'product_variant_id' => $r->product_variant_id, 'system_qty' => $r->qty]);
        }
    }

    public function completeCount(StockCount $c): StockCount
    {
        return DB::transaction(function () use ($c) {
            $c = StockCount::with('items')->lockForUpdate()->findOrFail($c->id);
            if ($c->status !== 'draft') {
                throw new RuntimeException('This count is already completed.');
            }
            foreach ($c->items as $i) {
                if ($i->counted_qty === null) {
                    continue; // গোনা হয়নি — বদলায় না
                }
                // system_qty = গোনার সময়ের পরিমাণ (CountSheet), তাই গোনার পরে বিক্রি/কেনা হলেও শুধু গরমিলটুকু ঠিক হয়
                $now = Qty::of($i->system_qty);
                $diff = Qty::of($i->counted_qty - $now);
                if (abs($diff) >= 0.0005) {
                    $this->move($i->product_id, $i->product_variant_id, $c->warehouse_id, $diff, 'count', $c, null, $c->count_no.' (counted '.Qty::fmt($i->counted_qty).', system '.Qty::fmt($now).')');
                }
            }
            $c->update(['status' => 'completed', 'completed_at' => now()]);

            return $c;
        });
    }
}
