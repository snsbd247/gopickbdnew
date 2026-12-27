<?php

namespace App\Services\Pharmacy;

use App\Models\Medicine;
use App\Models\Order;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseItem;
use App\Models\User;
use App\Models\WarehouseStock;
use App\Services\Inventory\Batches;
use App\Services\Order\CheckoutException;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Support\Qty;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * ফার্মেসি (plan.md §১৪.ঠ-৭)। ওষুধ সাধারণ প্রোডাক্ট; এখানে শুধু বাড়তি নিয়ম:
 * - দাম ব্যাচের MRP থেকে (আগে-মেয়াদ-শেষ ব্যাচ আগে), কখনো MRP-র বেশি নয়;
 * - প্রেসক্রিপশন লাগা ওষুধে ডাক্তার আর রোগীর নাম;
 * - একই জেনেরিক আর শক্তির অন্য কোম্পানির ওষুধ।
 * ডোজ বা প্রতিক্রিয়ার কোনো পরামর্শ এখানে নেই, দেয়াও হবে না।
 */
class Pharmacy
{
    public const NEED_RX = 'pharmacy.need_rx';         // প্রেসক্রিপশনের ওষুধে ডাক্তার-রোগী বাধ্যতামূলক (ডিফল্ট হ্যাঁ)
    public const LICENCE = 'pharmacy.licence';         // রসিদে ড্রাগ লাইসেন্স নম্বর
    public const ADD_AS = 'pharmacy.add_as';           // POS-এ চাপলে strip না piece
    public const RETURN_DAYS = 'pharmacy.return_days'; // মেয়াদের কত দিন আগে ফেরতের তালিকায়
    public const REFILL_SMS = 'pharmacy.refill_sms';   // নিয়মিত রোগীর রিমাইন্ডার (ডিফল্ট বন্ধ)
    public const REFILL_DAYS = 'pharmacy.refill_days';

    public const MAX_QTY = 99999; // পিসে বিক্রি, তাই ৯৯৯-এর সীমা এখানে ছোট

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled('pharmacy');
    }

    public function needRx(): bool
    {
        return (string) $this->settings->get(self::NEED_RX, '1') === '1';
    }

    public function licence(): ?string
    {
        return self::on() ? (trim((string) $this->settings->get(self::LICENCE)) ?: null) : null;
    }

    public function returnDays(): int
    {
        return max(1, min(720, (int) $this->settings->get(self::RETURN_DAYS, 90)));
    }

    /** @return Collection<int, Medicine> product_id => Medicine */
    public static function of(iterable $productIds): Collection
    {
        $ids = collect($productIds)->filter()->unique()->values();

        return self::on() && $ids->isNotEmpty() ? Medicine::whereIn('product_id', $ids)->get()->keyBy('product_id') : new Collection;
    }

    // ---------- দাম ----------

    /**
     * এই পরিমাণ কোন কোন ব্যাচ থেকে যাবে আর MRP ধরে মোট কত। Batches::take()-এর বিক্রির ক্রমই এখানে:
     * মেয়াদ থাকা (আগে শেষ আগে) → ব্যাচ ছাড়া মাল → মেয়াদ পেরোনো। কোনো ব্যাচে MRP না থাকলে null (আগের নিয়মে দাম)।
     */
    public function mrpTotal(int $productId, ?int $variantId, float $qty, int $warehouseId, float $price): ?float
    {
        $rows = ProductBatch::withoutGlobalScopes()->where('product_id', $productId)->where('product_variant_id', $variantId)->where('warehouse_id', $warehouseId)
            ->where('qty_left', '>', 0)->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')->get(['id', 'qty_left', 'mrp', 'expiry_date']);
        if ($rows->whereNotNull('mrp')->isEmpty()) {
            return null;
        }
        $today = now()->toDateString();
        [$old, $fresh] = $rows->partition(fn ($b) => $b->expiry_date !== null && $b->expiry_date->toDateString() < $today);
        $stock = Qty::of(WarehouseStock::where(['warehouse_id' => $warehouseId, 'product_id' => $productId, 'vkey' => $variantId ?? 0])->value('qty'));
        $queue = [...$fresh->map(fn ($b) => [$b->qty_left, $b->mrp]), [max(0, Qty::of($stock - $rows->sum('qty_left'))), null], ...(Batches::blocksExpired() ? [] : $old->map(fn ($b) => [$b->qty_left, $b->mrp]))];
        $sum = 0.0;
        $each = $price;
        foreach ($queue as [$have, $mrp]) {
            if ($qty <= 0.0005) {
                break;
            }
            if ($have <= 0) {
                continue;
            }
            $take = min($qty, (float) $have);
            $each = $mrp !== null ? (float) $mrp : $price;
            $sum += $take * $each;
            $qty = Qty::of($qty - $take);
        }

        return round($sum + max(0, $qty) * $each, 2);
    }

    // ---------- কেনা ----------

    /** বক্স/পাতা ধরে লেখা লাইন → পিস, আসল কেনা দাম (বোনাস আর ছাড় ধরে) আর এক পিসের MRP */
    public static function fillPack(PurchaseItem $i): void
    {
        $k = (array) $i->pack;
        $m = Medicine::where('product_id', $i->product_id)->first();
        if (! $m) {
            $i->pack = null;

            return;
        }
        $units = $m->units();
        $unit = isset($units[$k['unit'] ?? '']) ? $k['unit'] : 'piece';
        $c = self::packMath($units[$unit], $k);
        $i->pack = ['unit' => $unit, 'size' => $units[$unit], 'qty' => (float) ($k['qty'] ?? 0), 'bonus' => (float) ($k['bonus'] ?? 0), 'price' => (float) ($k['price'] ?? 0),
            'discount' => (float) ($k['discount'] ?? 0), 'mrp' => filled($k['mrp'] ?? null) ? (float) $k['mrp'] : null];
        [$i->qty, $i->line_total, $i->unit_cost, $i->mrp] = [$c['qty'], $c['total'], round($c['cost'], 2), $c['mrp']];
    }

    /** @return array{qty:float,total:float,cost:float,mrp:?float} */
    public static function packMath(int $size, array $k): array
    {
        $n = max(0, (float) ($k['qty'] ?? 0));
        $qty = Qty::of(($n + max(0, (float) ($k['bonus'] ?? 0))) * $size);
        $total = round($n * max(0, (float) ($k['price'] ?? 0)) * (1 - min(100, max(0, (float) ($k['discount'] ?? 0))) / 100), 2);

        return ['qty' => $qty, 'total' => $total, 'cost' => $qty > 0 ? $total / $qty : 0.0, 'mrp' => filled($k['mrp'] ?? null) && (float) $k['mrp'] > 0 ? round((float) $k['mrp'] / $size, 4) : null];
    }

    /** Receive করার আগে: ব্যাচ, মেয়াদ আছে, মেয়াদ পেরোয়নি, আর কেনা দাম MRP-র কম */
    public static function checkReceive(iterable $items): void
    {
        $items = collect($items);
        $med = self::of($items->pluck('product_id'));
        foreach ($items as $i) {
            if (! $med->has($i->product_id)) {
                continue;
            }
            $n = $i->description;
            if (! filled($i->batch_no) || ! $i->expiry_date) {
                throw new RuntimeException($n.': write the batch number and the expiry date.');
            }
            if ($i->expiry_date->lt(today())) {
                throw new RuntimeException($n.': this batch has already expired ('.$i->expiry_date->format('j M Y').').');
            }
            if ($i->mrp !== null && $i->eachCost() > (float) $i->mrp + 0.005) {
                throw new RuntimeException($n.': the cost is more than the MRP. Check box, strip and piece.');
            }
        }
    }

    // ---------- প্রেসক্রিপশন ----------

    /** @return array<int, string> কার্টের যে ওষুধগুলোয় প্রেসক্রিপশন লাগে (নাম) */
    public function rxNames(iterable $lines): array
    {
        $lines = collect($lines);
        $rx = self::of($lines->pluck('product_id'))->where('rx', true);

        return $lines->filter(fn ($l) => $rx->has($l['product_id'] ?? 0))->pluck('name')->unique()->values()->all();
    }

    /** বিক্রির আগে; যা রাখতে হবে ফেরত দেয় (null = রাখার কিছু নেই) */
    public function checkRx(array $lines, ?array $rx): ?array
    {
        $names = $this->rxNames($lines);
        $doctor = mb_substr(trim((string) ($rx['doctor'] ?? '')), 0, 160);
        $patient = mb_substr(trim((string) ($rx['patient'] ?? '')), 0, 120);
        if ($names && $this->needRx() && ($doctor === '' || $patient === '')) {
            throw new CheckoutException('rx', 'Prescription needed for '.implode(', ', array_slice($names, 0, 3)).'. Write the doctor and the patient.');
        }

        return $doctor === '' && $patient === '' ? null : ['doctor' => $doctor ?: '—', 'patient' => $patient ?: '—', 'patient_age' => mb_substr(trim((string) ($rx['age'] ?? '')), 0, 20) ?: null,
            'note' => mb_substr(trim((string) ($rx['note'] ?? '')), 0, 300) ?: null, 'photo' => $rx['photo'] ?? null];
    }

    public function afterSale(Order $o, ?array $rx, ?User $by): void
    {
        if ($rx) {
            Prescription::create($rx + ['order_id' => $o->id, 'customer_id' => $o->phone === \App\Services\Pos\PosService::WALK_IN_PHONE ? null : $o->customer_id, 'created_by' => $by?->id]);
        }
        app(Refills::class)->sold($o);
    }

    // ---------- কাউন্টার ----------

    /** একই জেনেরিক আর শক্তির অন্য ওষুধ, যেগুলো এই দোকানে আছে (বেশি স্টক আগে) */
    public function alternatives(int $productId, int $warehouseId, int $limit = 12): Collection
    {
        $m = Medicine::where('product_id', $productId)->first();
        if (! $m || $m->generic === '') {
            return collect();
        }
        $same = Medicine::where('generic', $m->generic)->where('product_id', '!=', $productId)
            ->when($m->strength, fn ($q) => $q->where('strength', $m->strength))->when($m->form, fn ($q) => $q->where(fn ($w) => $w->where('form', $m->form)->orWhereNull('form')))->get()->keyBy('product_id');
        $stock = $this->stock($same->keys(), $warehouseId);

        return Product::visible()->whereIn('id', $same->keys())->get()->filter(fn ($p) => ($stock[$p->id] ?? 0) > 0)
            ->each(fn ($p) => $p->setAttribute('shop_stock', $stock[$p->id])->setRelation('medicine', $same[$p->id]))->sortByDesc('shop_stock')->take($limit)->values();
    }

    /** @return Collection<int, float> বিক্রি করা যায় এমন স্টক */
    private function stock(iterable $ids, int $warehouseId): Collection
    {
        $all = WarehouseStock::where('warehouse_id', $warehouseId)->whereIn('product_id', $ids)->groupBy('product_id')->selectRaw('product_id, sum(qty) q')->pluck('q', 'product_id');
        $dead = Batches::blocksExpired() ? ProductBatch::withoutGlobalScopes()->where('warehouse_id', $warehouseId)->whereIn('product_id', $ids)->where('qty_left', '>', 0)
            ->where('expiry_date', '<', now()->toDateString())->groupBy('product_id')->selectRaw('product_id, sum(qty_left) q')->pluck('q', 'product_id') : collect();

        return $all->map(fn ($q, $id) => Qty::of($q - ($dead[$id] ?? 0)));
    }

    /** পণ্যের টাইলে: কোন ব্যাচ আগে যাবে, তার মেয়াদ আর MRP @return Collection<int, ProductBatch> */
    public function nextBatches(iterable $productIds, int $warehouseId): Collection
    {
        return ProductBatch::withoutGlobalScopes()->where('warehouse_id', $warehouseId)->whereIn('product_id', $productIds)->where('qty_left', '>', 0)
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', now()->toDateString()))
            ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')->get()->unique('product_id')->keyBy('product_id');
    }

    /** POS-এ এক চাপে কয় পিস */
    public function addQty(Medicine $m): int
    {
        return (string) $this->settings->get(self::ADD_AS, 'strip') === 'strip' ? $m->strip_size : 1;
    }

    /** রসিদ/ইনভয়েসের লাইন: "Batch A12 · Exp Dec 2027" @return array<int, string> order_item_id => লেখা */
    public static function receiptLines(iterable $items): array
    {
        if (! self::on()) {
            return [];
        }
        $items = collect($items);
        $med = self::of($items->pluck('product_id'));

        return collect(app(Batches::class)->forOrderItems($items->pluck('id')->all()))->map(fn ($rows, $id) => collect($rows)->map(fn ($b) => 'Batch '.$b['no'].($b['expiry'] ? ' · Exp '.$b['expiry']->format('m/Y') : '')
            .(count($rows) > 1 ? ' ('.Qty::fmt($b['qty']).')' : ''))->implode(', '))
            ->filter(fn ($t, $id) => $med->has($items->firstWhere('id', $id)?->product_id))->all();
    }
}
