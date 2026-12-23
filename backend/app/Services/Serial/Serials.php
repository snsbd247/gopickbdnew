<?php

namespace App\Services\Serial;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\SerialEvent;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * সিরিয়াল নম্বর (মডিউল serials, ফেজ ১১ — v1.33.0, plan.md §১৪.ঝ)।
 * - সংখ্যার স্টক (warehouse_stocks) আগের মতোই চলে; এখানে প্রতিটা পিসের আলাদা হিসাব।
 * - কেনা: পারচেজ Receive-এ সিরিয়াল (স্ক্যান/পেস্ট/নিজে বানানো) → in_stock।
 * - বিক্রি: POS-এ স্ক্যান, অর্ডারে "Assign serials" → sold; ওয়ারেন্টি শুরু = ডেলিভারির দিন (POS = বিক্রির দিন)।
 * - বাতিল/এডিট → আবার in_stock; রিটার্ন → QC অনুযায়ী in_stock / damaged / at_supplier।
 */
class Serials
{
    public const MODULE = 'serials';

    public const PREFIX = 'serial.prefix';

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    /** সব শাখা মিলিয়ে (সার্ভিসের ভেতরে শাখার ফিল্টার খাটে না) */
    public static function q(): Builder
    {
        return ProductSerial::withoutGlobalScope('branch');
    }

    public static function tracked(?int $productId): bool
    {
        return $productId && self::on() && (bool) Product::withTrashed()->whereKey($productId)->value('track_serial');
    }

    /** স্ক্যানার/পেস্ট: প্রতি লাইনে (বা কমা/ট্যাবে) একটা; ফাঁকা বাদ, যেমন আছে তেমন ক্রমে */
    public static function parse(?string $text): array
    {
        $list = preg_split('/[\r\n,;\t]+/', (string) $text) ?: [];

        return array_values(array_filter(array_map(fn ($s) => mb_substr(trim($s), 0, 100), $list), fn ($s) => $s !== ''));
    }

    public static function duplicates(array $list): array
    {
        $seen = [];
        $dup = [];
        foreach ($list as $s) {
            $k = mb_strtolower($s);
            isset($seen[$k]) ? $dup[$s] = true : $seen[$k] = true;
        }

        return array_keys($dup);
    }

    /**
     * দোকানের নিজের নম্বর: PREFIX-০০০০১ (সেটিং থেকে প্রিফিক্স; কখনো একই নম্বর দুবার নয়)।
     * শাখার কম্পিউটারে (অফলাইন সিংক) শাখার নম্বর যোগ হয় (SN-B3-00001) — দুই জায়গায় একই নম্বর হয় না।
     */
    public function generate(int $count): array
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) app(SettingsRepository::class)->get(self::PREFIX, 'SN')) ?: 'SN');
        if (\App\Sync\Node::isLocal() && \App\Sync\Node::branchId()) {
            $prefix .= '-B'.\App\Sync\Node::branchId();
        }
        $n = (int) self::q()->where('generated', true)->where('serial', 'like', $prefix.'-%')->pluck('serial')
            ->map(fn ($c) => preg_match('/^'.preg_quote($prefix, '/').'-(\d+)$/', $c, $m) ? (int) $m[1] : 0)->max();
        $out = [];
        while (count($out) < $count) {
            $n++;
            $code = $prefix.'-'.str_pad((string) $n, 5, '0', STR_PAD_LEFT);
            if (! self::q()->where('serial', $code)->exists()) {
                $out[] = $code;
            }
        }

        return $out;
    }

    public function log(ProductSerial $s, string $event, ?string $note = null, ?Model $ref = null, ?int $by = null): void
    {
        SerialEvent::create(['product_serial_id' => $s->id, 'event' => $event, 'note' => $note ? mb_substr($note, 0, 255) : null,
            'reference_type' => $ref?->getMorphClass(), 'reference_id' => $ref?->getKey(), 'user_id' => $by ?? auth()->id()]);
    }

    // ---------- কেনা ----------

    /** Receive-এর আগে যাচাই: ঠিক qty-টা নম্বর, তালিকায় দুবার নয়, আগে থেকে নেই */
    public function checkPurchase(Purchase $p): void
    {
        if (! self::on()) {
            return;
        }
        $all = [];
        foreach ($p->items as $item) {
            if (! self::tracked($item->product_id)) {
                continue;
            }
            $name = $item->description ?: 'Product';
            if (floor((float) $item->qty) != (float) $item->qty) {
                throw new RuntimeException("{$name}: serial-number products are counted in whole pieces.");
            }
            if ($item->auto_serial && self::parse($item->serials) === []) {
                continue; // Receive-এ নম্বর বানানো হবে
            }
            $list = self::parse($item->serials);
            if (count($list) !== (int) $item->qty) {
                throw new RuntimeException("{$name}: ".(int) $item->qty.' pieces but '.count($list).' serial numbers. Scan or paste one number per piece, or tick "Make numbers for me".');
            }
            if ($d = self::duplicates($list)) {
                throw new RuntimeException("{$name}: the same serial number twice — ".implode(', ', array_slice($d, 0, 5)));
            }
            $have = self::q()->where('product_id', $item->product_id)->whereIn('serial', $list)->pluck('serial')->all();
            if ($have) {
                throw new RuntimeException("{$name}: already in the system — ".implode(', ', array_slice($have, 0, 5)));
            }
            foreach ($list as $s) {
                $k = $item->product_id.'|'.mb_strtolower($s);
                if (isset($all[$k])) {
                    throw new RuntimeException("{$name}: serial {$s} is on two lines of this purchase.");
                }
                $all[$k] = true;
            }
        }
    }

    /** পারচেজের একটা লাইন গুদামে ঢুকল → প্রতিটা পিস in_stock */
    public function receiveItem(Purchase $p, PurchaseItem $item, ?int $variantId, int $warehouseId, float $landed): void
    {
        if (! self::tracked($item->product_id)) {
            return;
        }
        $product = Product::withTrashed()->find($item->product_id);
        $list = self::parse($item->serials);
        $generated = false;
        if ($list === [] && $item->auto_serial) {
            $list = $this->generate((int) $item->qty);
            $item->forceFill(['serials' => implode("\n", $list)])->saveQuietly();
            $generated = true;
        }
        $supplierUntil = $product->supplier_warranty_months ? $p->purchase_date?->copy()->addMonths($product->supplier_warranty_months) : null;
        foreach ($list as $code) {
            $s = ProductSerial::create([
                'product_id' => $product->id, 'product_variant_id' => $variantId, 'serial' => $code, 'warehouse_id' => $warehouseId,
                'status' => ProductSerial::IN_STOCK, 'purchase_id' => $p->id, 'supplier_id' => $p->supplier_id, 'unit_cost' => $landed,
                'supplier_warranty_until' => $supplierUntil, 'warranty_months' => $product->warranty_months, 'generated' => $generated,
            ]);
            $this->log($s, 'received', 'Purchase '.$p->purchase_no, $p);
        }
    }

    // ---------- বিক্রি ----------

    /** লাইনে কতগুলো সিরিয়াল বসানো আছে */
    public static function assignedTo(OrderItem $item): Collection
    {
        return self::q()->where('order_item_id', $item->id)->whereIn('status', [ProductSerial::SOLD, ProductSerial::CLAIM, ProductSerial::AT_SUPPLIER])->orderBy('id')->get();
    }

    /** সিরিয়াল ছাড়া কোন লাইন বাকি (null = সব ঠিক) — কুরিয়ারে পাঠানো/Shipped-এর আগে */
    public static function missing(Order $o): ?string
    {
        if (! self::on()) {
            return null;
        }
        $miss = [];
        foreach ($o->items()->get() as $item) {
            if (! self::tracked($item->product_id)) {
                continue;
            }
            $need = (int) round((float) $item->qty) - self::q()->where('order_item_id', $item->id)->count();
            if ($need > 0) {
                $miss[] = $item->product_name.' ×'.$need;
            }
        }

        return $miss ? implode(', ', $miss) : null;
    }

    /**
     * লাইনে সিরিয়াল বসানো (অর্ডারের পাতা "Assign serials", POS)। আগের বসানোগুলো বাদ দিয়ে নতুন তালিকা।
     *
     * @param  string[]  $codes
     */
    public function assign(OrderItem $item, array $codes, ?User $by = null, ?int $warehouseId = null): void
    {
        $order = $item->order()->withoutGlobalScope('branch')->first();
        $codes = array_values(array_unique(array_map('trim', array_filter($codes, fn ($c) => trim((string) $c) !== ''))));
        if (count($codes) > (int) round((float) $item->qty)) {
            throw new RuntimeException("{$item->product_name}: {$item->qtyLabel()} ordered, but ".count($codes).' serial numbers given.');
        }
        DB::transaction(function () use ($item, $codes, $by, $order, $warehouseId) {
            $rows = [];
            foreach ($codes as $code) {
                $s = self::q()->where('product_id', $item->product_id)->where('serial', $code)->lockForUpdate()->first();
                if (! $s) {
                    throw new RuntimeException("Serial {$code} is not in stock for {$item->product_name}.");
                }
                if ($s->order_item_id === $item->id) {
                    $rows[] = $s;

                    continue;
                }
                if ($s->status !== ProductSerial::IN_STOCK) {
                    throw new RuntimeException("Serial {$code} is ".(ProductSerial::STATUSES[$s->status] ?? $s->status).($s->order_id ? ' (order '.Order::withoutGlobalScope('branch')->whereKey($s->order_id)->value('order_no').')' : '').'.');
                }
                if ($item->product_variant_id && $s->product_variant_id && $s->product_variant_id !== $item->product_variant_id) {
                    throw new RuntimeException("Serial {$code} is a different size/model.");
                }
                if ($warehouseId && $s->warehouse_id && $s->warehouse_id !== $warehouseId) {
                    throw new RuntimeException("Serial {$code} is in another warehouse ({$s->warehouse?->name}).");
                }
                $rows[] = $s;
            }
            // আগের যেগুলো আর নেই → আবার স্টকে
            $keep = collect($rows)->pluck('id')->all();
            foreach (self::q()->where('order_item_id', $item->id)->whereNotIn('id', $keep ?: [0])->get() as $old) {
                $this->toStock($old, 'released', 'Removed from order '.$order?->order_no, $by);
            }
            $delivered = $order && in_array($order->status, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true);
            foreach ($rows as $s) {
                if ($s->order_item_id === $item->id) {
                    continue;
                }
                $months = Product::withTrashed()->whereKey($item->product_id)->value('warranty_months');
                $start = $delivered ? ($order->delivered_at ?? now())->toDateString() : null;
                $s->update([
                    'status' => ProductSerial::SOLD, 'order_id' => $item->order_id, 'order_item_id' => $item->id, 'customer_id' => $order?->customer_id,
                    'sold_at' => now(), 'warranty_months' => $months, 'warranty_starts' => $start,
                    'warranty_until' => $start && $months ? \Illuminate\Support\Carbon::parse($start)->addMonths($months)->toDateString() : null,
                ]);
                $this->log($s, 'sold', 'Order '.$order?->order_no, $order, $by?->id);
            }
        });
    }

    /** POS: বিলের লাইনে স্ক্যান করা সিরিয়াল (qty = সিরিয়ালের সংখ্যা) — চেকআউটের ভেতরে */
    public function checkPosLine(array $line, int $warehouseId): void
    {
        if (! self::tracked((int) $line['product_id'])) {
            return;
        }
        $codes = array_values(array_filter((array) ($line['serials'] ?? [])));
        $name = Product::withTrashed()->find($line['product_id'])?->name ?? 'Product';
        if (count($codes) !== (int) round((float) $line['qty'])) {
            throw new RuntimeException($name.': scan the serial number of each piece ('.count($codes).' of '.(int) $line['qty'].' scanned).');
        }
        foreach ($codes as $c) {
            $s = self::q()->where('product_id', $line['product_id'])->where('serial', $c)->first();
            if (! $s || $s->status !== ProductSerial::IN_STOCK) {
                throw new RuntimeException("Serial {$c} is not in stock.");
            }
            if ($s->warehouse_id && $s->warehouse_id !== $warehouseId) {
                throw new RuntimeException("Serial {$c} is in another warehouse ({$s->warehouse?->name}).");
            }
        }
    }

    /** স্ক্যান করা কোড কোনো স্টকের সিরিয়াল কিনা (POS) */
    public static function inStock(string $code, ?int $warehouseId = null): ?ProductSerial
    {
        if (! self::on() || trim($code) === '') {
            return null;
        }

        return self::q()->where('serial', trim($code))->where('status', ProductSerial::IN_STOCK)
            ->when($warehouseId, fn ($q) => $q->where(fn ($w) => $w->where('warehouse_id', $warehouseId)->orWhereNull('warehouse_id')))
            ->whereHas('product', fn ($p) => $p->where('track_serial', true))->first();
    }

    /** ডেলিভারি হলো → ওয়ারেন্টি শুরু (যেগুলোর এখনো শুরু হয়নি) */
    public function startWarranty(Order $o): void
    {
        if (! self::on()) {
            return;
        }
        $start = ($o->delivered_at ?? now())->copy()->startOfDay();
        foreach (self::q()->where('order_id', $o->id)->where('status', ProductSerial::SOLD)->whereNull('warranty_starts')->get() as $s) {
            $s->update(['warranty_starts' => $start->toDateString(),
                'warranty_until' => $s->warranty_months ? $start->copy()->addMonths($s->warranty_months)->toDateString() : null]);
            $this->log($s, 'warranty_start', $s->warranty_until ? 'Warranty till '.$s->warranty_until->format('j M Y') : null, $o);
        }
    }

    /** ডেলিভারি বাতিল (Undo delivery) → ওয়ারেন্টি আবার "ডেলিভারির পর শুরু" */
    public function clearWarranty(Order $o): void
    {
        if (self::on()) {
            self::q()->where('order_id', $o->id)->where('status', ProductSerial::SOLD)->update(['warranty_starts' => null, 'warranty_until' => null]);
        }
    }

    /** বাতিল / এডিট / ফেরত (রিটার্ন মডিউল ছাড়া) → অর্ডারের সব সিরিয়াল আবার স্টকে */
    public function releaseOrder(Order $o, string $note = 'Order cancelled'): void
    {
        foreach (self::q()->where('order_id', $o->id)->where('status', ProductSerial::SOLD)->get() as $s) {
            $this->toStock($s, 'released', $note.' '.$o->order_no);
        }
    }

    /** রিটার্ন QC: লাইনের qty-টা সিরিয়াল ফেরত (শেষে বসানোগুলো আগে) — restock|damaged|repair|supplier */
    public function returnItem(int $orderItemId, float $qty, string $condition, int $warehouseId, ?Model $ref = null): void
    {
        $status = match ($condition) {
            'restock' => ProductSerial::IN_STOCK,
            'supplier' => ProductSerial::AT_SUPPLIER,
            default => ProductSerial::DAMAGED,
        };
        $rows = self::q()->where('order_item_id', $orderItemId)->where('status', ProductSerial::SOLD)->orderByDesc('id')->limit((int) round($qty))->get();
        foreach ($rows as $s) {
            $s->update(['status' => $status, 'warehouse_id' => $warehouseId, 'order_id' => null, 'order_item_id' => null, 'customer_id' => null,
                'sold_at' => null, 'warranty_starts' => null, 'warranty_until' => null]);
            $this->log($s, 'returned', 'Condition: '.$condition, $ref);
        }
    }

    public function toStock(ProductSerial $s, string $event, ?string $note = null, ?User $by = null): void
    {
        $s->update(['status' => ProductSerial::IN_STOCK, 'order_id' => null, 'order_item_id' => null, 'customer_id' => null,
            'sold_at' => null, 'warranty_starts' => null, 'warranty_until' => null]);
        $this->log($s, $event, $note, null, $by?->id);
    }

    // ---------- গুদাম বদল ----------

    /** ট্রান্সফারের লাইনের সিরিয়াল যাচাই (পাঠানোর গুদামে in_stock, সংখ্যা = qty) */
    public function checkTransfer(StockTransfer $t): void
    {
        if (! self::on()) {
            return;
        }
        foreach ($t->items as $i) {
            if (! self::tracked($i->product_id)) {
                continue;
            }
            $name = $i->product?->name ?? 'Product';
            $list = self::parse($i->serials);
            if (count($list) !== (int) round((float) $i->qty)) {
                throw new RuntimeException("{$name}: scan the serial number of each piece being moved (".count($list).' of '.(int) $i->qty.').');
            }
            foreach ($list as $c) {
                $s = self::q()->where('product_id', $i->product_id)->where('serial', $c)->first();
                if (! $s || $s->status !== ProductSerial::IN_STOCK || (int) $s->warehouse_id !== (int) $t->from_warehouse_id) {
                    throw new RuntimeException("Serial {$c} is not in stock in the sending warehouse.");
                }
            }
        }
    }

    /** $step: 'send' (পথে) | 'receive' (পৌঁছাল) | 'complete' (একবারে) | 'return' (পথে থাকা বাতিল → পাঠানো গুদামে ফেরত) */
    public function moveTransfer(StockTransfer $t, string $step): void
    {
        if (! self::on()) {
            return;
        }
        foreach ($t->items as $i) {
            if (! self::tracked($i->product_id)) {
                continue;
            }
            foreach (self::parse($i->serials) as $c) {
                $s = self::q()->where('product_id', $i->product_id)->where('serial', $c)->first();
                if (! $s) {
                    continue;
                }
                if ($step === 'send') {
                    $s->update(['status' => ProductSerial::IN_TRANSIT]);
                    $this->log($s, 'transfer_out', $t->transfer_no, $t);
                } elseif ($step === 'return') {
                    if ($s->status !== ProductSerial::IN_TRANSIT) {
                        continue; // এর মধ্যে অন্য কাজে লেগেছে — ছোঁয়া হয় না
                    }
                    $s->update(['status' => ProductSerial::IN_STOCK, 'warehouse_id' => $t->from_warehouse_id]);
                    $this->log($s, 'transfer_in', $t->transfer_no.' (cancelled, back to sender)', $t);
                } else {
                    $s->update(['status' => ProductSerial::IN_STOCK, 'warehouse_id' => $t->to_warehouse_id]);
                    $this->log($s, 'transfer_in', $t->transfer_no, $t);
                }
            }
        }
    }

    // ---------- স্টক চেক ----------

    /**
     * গুদামে স্ক্যান করা সিরিয়াল বনাম সিস্টেম: [ok, missing (সিস্টেমে আছে, স্ক্যানে নেই), unknown (স্ক্যানে আছে, এই গুদামের স্টকে নেই)]
     *
     * @return array{ok: Collection, missing: Collection, unknown: array}
     */
    public function audit(int $warehouseId, array $scanned, ?int $productId = null): array
    {
        $stock = self::q()->with('product:id,name')->where('warehouse_id', $warehouseId)->where('status', ProductSerial::IN_STOCK)
            ->when($productId, fn ($q) => $q->where('product_id', $productId))->get();
        $set = collect($scanned)->mapWithKeys(fn ($s) => [mb_strtolower($s) => $s]);
        $ok = $stock->filter(fn ($s) => $set->has(mb_strtolower($s->serial)));
        $missing = $stock->reject(fn ($s) => $set->has(mb_strtolower($s->serial)));
        $known = $stock->mapWithKeys(fn ($s) => [mb_strtolower($s->serial) => true]);
        $unknown = $set->reject(fn ($v, $k) => $known->has($k))->values()->all();

        return ['ok' => $ok->values(), 'missing' => $missing->values(), 'unknown' => $unknown];
    }

    /** হারানো/নষ্ট বা আবার পাওয়া — সংখ্যার স্টকও সাথে বদলায় */
    public function setCondition(ProductSerial $s, string $to, ?string $note = null, ?User $by = null): void
    {
        DB::transaction(function () use ($s, $to, $note, $by) {
            $s = self::q()->lockForUpdate()->findOrFail($s->id);
            $stock = app(\App\Services\Inventory\StockService::class);
            $wh = $s->warehouse_id ?: $stock->defaultWarehouse()->id;
            if (in_array($to, [ProductSerial::DAMAGED, ProductSerial::LOST], true)) {
                if ($s->status !== ProductSerial::IN_STOCK) {
                    throw new RuntimeException('Only a piece in stock can be marked '.strtolower(ProductSerial::STATUSES[$to]).'.');
                }
                $stock->move($s->product_id, $s->product_variant_id, $wh, -1, $to === ProductSerial::LOST ? 'count' : 'damage', $s,
                    $s->unit_cost !== null ? (float) $s->unit_cost : null, 'Serial '.$s->serial.' '.$to.($note ? ' — '.$note : ''));
                $s->update(['status' => $to]);
                $this->log($s, $to, $note, null, $by?->id);
            } elseif ($to === ProductSerial::IN_STOCK) {
                if (! in_array($s->status, [ProductSerial::DAMAGED, ProductSerial::LOST, ProductSerial::AT_SUPPLIER, ProductSerial::REPLACED], true)) {
                    throw new RuntimeException('This piece is '.(ProductSerial::STATUSES[$s->status] ?? $s->status).'.');
                }
                $stock->move($s->product_id, $s->product_variant_id, $wh, 1, 'adjustment', $s,
                    $s->unit_cost !== null ? (float) $s->unit_cost : null, 'Serial '.$s->serial.' back in stock'.($note ? ' — '.$note : ''));
                $s->update(['status' => ProductSerial::IN_STOCK]);
                $this->log($s, 'found', $note, null, $by?->id);
            }
        });
    }

    /** হাতে সিরিয়াল যোগ (আগের স্টকের মাল — মডিউল চালুর আগে কেনা) — সংখ্যার স্টক বদলায় না */
    public function addExisting(int $productId, ?int $variantId, int $warehouseId, array $codes, ?User $by = null): int
    {
        if (! self::tracked($productId)) {
            throw new RuntimeException('Turn on "Track serial numbers" for this product first.');
        }
        if ($d = self::duplicates($codes)) {
            throw new RuntimeException('The same serial number twice — '.implode(', ', array_slice($d, 0, 5)));
        }
        $have = self::q()->where('product_id', $productId)->whereIn('serial', $codes)->pluck('serial')->all();
        if ($have) {
            throw new RuntimeException('Already in the system — '.implode(', ', array_slice($have, 0, 5)));
        }
        $p = Product::withTrashed()->find($productId);

        return DB::transaction(function () use ($codes, $p, $variantId, $warehouseId, $by) {
            foreach ($codes as $c) {
                $s = ProductSerial::create(['product_id' => $p->id, 'product_variant_id' => $variantId, 'serial' => $c, 'warehouse_id' => $warehouseId,
                    'status' => ProductSerial::IN_STOCK, 'unit_cost' => $p->cost_price, 'warranty_months' => $p->warranty_months]);
                $this->log($s, 'added', 'Existing stock', null, $by?->id);
            }

            return count($codes);
        });
    }

    // ---------- ওয়ারেন্টি খোঁজা ----------

    /** ইনভয়েস/রসিদে লাইনের নিচে: "S/N ABC123 · Warranty till 20 Dec 2027" (বা সিরিয়াল ছাড়া "Warranty: 12 months") */
    public static function invoiceLines(OrderItem $item, Order $o): array
    {
        if (! self::on() || ! $item->product_id) {
            return [];
        }
        $months = (int) Product::withTrashed()->whereKey($item->product_id)->value('warranty_months');
        $out = [];
        foreach (self::assignedTo($item) as $s) {
            $out[] = 'S/N '.$s->serial.($s->warranty_until ? ' · Warranty till '.$s->warranty_until->format('j M Y') : ($s->warranty_months ? ' · Warranty '.$s->warranty_months.' months' : ''));
        }
        if (! $out && $months) {
            $until = self::itemWarrantyUntil($item, $o);
            $out[] = $until ? 'Warranty till '.$until->format('j M Y') : 'Warranty '.$months.' months (from delivery)';
        }

        return $out;
    }

    /** সিরিয়াল ছাড়া পণ্যের ওয়ারেন্টি: ইনভয়েসের তারিখ (ডেলিভারি) + প্রোডাক্টের মাস */
    public static function itemWarrantyUntil(OrderItem $item, Order $o): ?\Illuminate\Support\Carbon
    {
        $months = (int) Product::withTrashed()->whereKey($item->product_id)->value('warranty_months');
        if (! $months || ! $o->delivered_at || ! in_array($o->status, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true)) {
            return null;
        }

        return $o->delivered_at->copy()->startOfDay()->addMonths($months);
    }

    /**
     * সিরিয়াল, ফোন বা ইনভয়েস (অর্ডার) নম্বর দিয়ে খোঁজা।
     * ফেরত: [['serial' => ?ProductSerial, 'item' => ?OrderItem, 'order' => ?Order, 'name' => .., 'until' => ?Carbon, 'state' => [label, tone]]]
     */
    public function lookup(string $q, int $limit = 50): Collection
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return collect();
        }
        $out = collect();
        $phone = \App\Support\Phone::normalize($q);
        $serials = self::q()->with(['product', 'variant', 'order', 'customer'])
            ->where(fn ($w) => $w->where('serial', $q)
                ->orWhereHas('order', fn ($o) => $o->withoutGlobalScope('branch')->where('order_no', $q))
                ->when($phone, fn ($w) => $w->orWhereHas('order', fn ($o) => $o->withoutGlobalScope('branch')->where('phone', $phone))))
            ->limit($limit)->get();
        foreach ($serials as $s) {
            $out->push(['serial' => $s, 'item' => $s->orderItem, 'order' => $s->order, 'name' => $s->label(), 'until' => $s->warranty_until, 'state' => $s->warrantyState()]);
        }
        // সিরিয়াল ছাড়া পণ্য (ওয়ারেন্টি আছে) — অর্ডার/ফোন দিয়ে
        $orders = Order::withoutGlobalScope('branch')->with('items')->where('order_no', $q)
            ->when($phone, fn ($w) => $w->orWhere('phone', $phone))->latest('id')->limit(20)->get();
        foreach ($orders as $o) {
            foreach ($o->items as $item) {
                if (! $item->product_id || (self::tracked($item->product_id) && self::q()->where('order_item_id', $item->id)->exists())) {
                    continue;
                }
                $months = (int) Product::withTrashed()->whereKey($item->product_id)->value('warranty_months');
                if (! $months) {
                    continue;
                }
                $until = self::itemWarrantyUntil($item, $o);
                $state = ! $until ? ['Starts on delivery', 'blue'] : ($until->endOfDay()->isPast() ? ['Expired '.$until->format('j M Y'), 'red'] : ['Till '.$until->format('j M Y').' ('.(int) now()->startOfDay()->diffInDays($until).' days left)', 'green']);
                $out->push(['serial' => null, 'item' => $item, 'order' => $o, 'name' => $item->product_name.($item->variant_label ? ' ('.$item->variant_label.')' : ''), 'until' => $until, 'state' => $state]);
            }
        }

        return $out->take($limit)->values();
    }
}
