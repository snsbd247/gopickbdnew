<?php

namespace App\Services\Inventory;

use App\Filament\Pages\StockLevels;
use App\Jobs\SendPurchaseOrderSms;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\Report\DashboardData;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use App\Support\Phone;
use App\Support\Qty;
use App\Sync\Node;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Purchase order + রি-অর্ডারের পরামর্শ (plan.md §১৪.ট-৬)।
 * Receive করলে যতটা এসেছে ততটার আগের Purchase তৈরি হয়ে সাথে সাথে Received — স্টক, কেনা দাম, সাপ্লায়ারের বাকি আগের নিয়মে।
 */
class PurchaseOrders
{
    public const MODULE = 'purchase_orders';
    public const DAYS = 'purchase_orders.stock_days';
    public const PREFIX = 'SO-';
    public const SALES_DAYS = 30;

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && Modules::enabled('purchases') && ! Node::isLocal();
    }

    /** কত দিনের মাল রাখা হবে */
    public function stockDays(): int
    {
        $v = $this->settings->get(self::DAYS);

        return is_numeric($v) ? max(1, min(180, (int) $v)) : 15;
    }

    /**
     * @param  array{supplier_id:int, warehouse_id?:?int, order_date?:?string, expected_on?:?string, note?:?string,
     *   items:array<int, array{product_id:int, variant_id:?int, qty:float, unit_cost:float}>}  $d
     */
    public function save(?PurchaseOrder $po, array $d, ?User $by): PurchaseOrder
    {
        $items = $this->lines($d['items'] ?? []);

        return DB::transaction(function () use ($po, $d, $items, $by) {
            $data = [
                'supplier_id' => (int) $d['supplier_id'], 'warehouse_id' => $d['warehouse_id'] ?? $po?->warehouse_id ?? app(StockService::class)->defaultWarehouse()->id,
                'order_date' => $d['order_date'] ?? $po?->order_date?->toDateString() ?? today()->toDateString(), 'expected_on' => $d['expected_on'] ?? null, 'note' => $d['note'] ?? null,
                'total' => round(array_sum(array_map(fn ($i) => $i['qty'] * $i['unit_cost'], $items)), 2),
            ];
            if ($po) {
                $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
                if (! $po->canChange()) {
                    throw new RuntimeException("Order {$po->order_no} cannot be changed now.");
                }
                $po->update($data);
                $po->items()->delete();
            } else {
                $last = PurchaseOrder::query()->lockForUpdate()->orderByDesc('id')->value('order_no');
                $n = $last ? (int) substr((string) $last, strlen(self::PREFIX)) + 1 : 1;
                $po = PurchaseOrder::create($data + ['order_no' => self::PREFIX.str_pad((string) $n, 5, '0', STR_PAD_LEFT), 'token' => Str::random(32),
                    'status' => PurchaseOrder::DRAFT, 'created_by' => $by?->id]);
            }
            $po->items()->createMany($items);

            return $po->load('items');
        });
    }

    private function lines(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $p = Product::with('variants')->find((int) $r['product_id']);
            if (! $p) {
                throw new RuntimeException('A product in this order no longer exists.');
            }
            $v = ! empty($r['variant_id']) ? $p->variants->firstWhere('id', (int) $r['variant_id']) : null;
            $name = $p->getTranslation('name', 'en');
            if ($p->has_variants && $p->variants->isNotEmpty() && ! $v) {
                throw new RuntimeException("{$name}: choose the variant.");
            }
            $qty = Qty::of($r['qty']);
            if (! Qty::validFor($p, $qty)) {
                throw new RuntimeException("{$name}: enter a correct quantity.");
            }
            $k = $p->id.'-'.($v?->id ?? 0);
            if (isset($out[$k])) {
                throw new RuntimeException("{$name} is in the list twice.");
            }
            $out[$k] = ['product_id' => $p->id, 'product_variant_id' => $v?->id, 'description' => mb_substr($name.($v ? ' — '.$v->label() : ''), 0, 255),
                'qty' => $qty, 'unit_cost' => round(max(0, (float) $r['unit_cost']), 2)];
        }
        if (! $out) {
            throw new RuntimeException('Add at least one product.');
        }

        return array_values($out);
    }

    public function smsText(PurchaseOrder $po): string
    {
        return Brand::name().': purchase order '.$po->order_no.' ('.$po->items->count().' items)'.($po->expected_on ? ', needed by '.$po->expected_on->format('j M') : '').'. See: '.$po->publicUrl();
    }

    public function send(PurchaseOrder $po, bool $sms): void
    {
        if (! in_array($po->status, [PurchaseOrder::DRAFT, ...PurchaseOrder::INCOMING], true)) {
            throw new RuntimeException("Order {$po->order_no} is already {$po->status}.");
        }
        if ($sms && ! Phone::normalize((string) $po->supplier?->phone)) {
            throw new RuntimeException('This supplier has no valid mobile number. Add it in Purchases → Suppliers.');
        }
        $po->update(['sent_at' => now()] + ($po->status === PurchaseOrder::DRAFT ? ['status' => PurchaseOrder::SENT] : []));
        if ($sms) {
            SendPurchaseOrderSms::dispatch($po->id, $this->smsText($po->loadMissing('items')));
        }
    }

    /**
     * যতটা এসেছে → Purchase (Received)। সব এলে Received, নইলে Partly received।
     *
     * @param  array<int, array{id:int, qty:float|string|null, unit_cost?:float|string|null, batch_no?:?string, expiry_date?:?string, serials?:?string, auto_serial?:?bool}>  $rows
     */
    public function receive(PurchaseOrder $po, array $rows, ?User $by, float $otherCost = 0, ?string $note = null): Purchase
    {
        return DB::transaction(function () use ($po, $rows, $by, $otherCost, $note) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            if (! $po->canReceive()) {
                throw new RuntimeException("Order {$po->order_no} is already {$po->status}.");
            }
            $items = $po->items()->with('product')->lockForUpdate()->get()->keyBy('id');
            $lines = [];
            $med = \App\Services\Pharmacy\Pharmacy::of($items->pluck('product_id'));
            foreach ($rows as $r) {
                $i = $items->get((int) ($r['id'] ?? 0));
                $qty = Qty::of($r['qty'] ?? 0);
                if (! $i || $qty <= 0) {
                    continue;
                }
                if (! Qty::validFor($i->product, $qty)) {
                    throw new RuntimeException("{$i->description}: enter a correct quantity.");
                }
                if ($qty > $i->left() + 0.0005) {
                    throw new RuntimeException("{$i->description}: only ".Qty::fmt($i->left()).' left to receive.');
                }
                $cost = is_numeric($r['unit_cost'] ?? null) ? round(max(0, (float) $r['unit_cost']), 2) : $i->unit_cost;
                $lines[$i->id] = ['product_id' => $i->product_id, 'product_variant_id' => $i->product_variant_id, 'description' => $i->description, 'qty' => $qty, 'unit_cost' => $cost,
                    'line_total' => round($qty * $cost, 2), 'batch_no' => $r['batch_no'] ?? null, 'expiry_date' => $r['expiry_date'] ?? null, 'mrp' => ($m = $med->get($i->product_id)) && (float) ($r['mrp'] ?? 0) > 0 ? round((float) $r['mrp'] / $m->strip_size, 4) : null,
                    'serials' => $r['serials'] ?? null, 'auto_serial' => (bool) ($r['auto_serial'] ?? false)];
            }
            if (! $lines) {
                throw new RuntimeException('Enter how many came.');
            }
            $svc = app(PurchaseService::class);
            $p = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $po->supplier_id, 'warehouse_id' => $po->warehouse_id, 'purchase_date' => today()->toDateString(),
                'status' => Purchase::ORDERED, 'other_cost' => round(max(0, $otherCost), 2), 'note' => trim('From order '.$po->order_no.'. '.$note), 'created_by' => $by?->id]);
            $p->items()->createMany(array_values($lines));
            $svc->recalc($p);
            $p = $svc->receive($p, $by); // স্টক, সিরিয়াল, গড় কেনা দাম, হিসাব
            foreach ($lines as $id => $l) {
                PurchaseOrderItem::whereKey($id)->increment('received_qty', $l['qty']);
            }
            $po->purchases()->attach($p->id, ['created_at' => now()]);
            $left = $po->items()->get()->sum(fn (PurchaseOrderItem $i) => $i->left());
            $po->update(['status' => $left > 0 ? PurchaseOrder::PARTIAL : PurchaseOrder::RECEIVED]);

            return $p;
        });
    }

    /** মাল আসেনি → বাতিল; কিছু এসেছে, বাকিটা আর আসবে না → Received (বাকিটা "আসার পথে" আর ধরা হয় না) */
    public function close(PurchaseOrder $po): void
    {
        DB::transaction(function () use ($po) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($po->id);
            if (! $po->canReceive()) {
                throw new RuntimeException("Order {$po->order_no} is already {$po->status}.");
            }
            $po->update(['status' => $po->status === PurchaseOrder::PARTIAL ? PurchaseOrder::RECEIVED : PurchaseOrder::CANCELLED]);
        });
    }

    /**
     * কম স্টকের পণ্য/ভ্যারিয়েন্ট: কত আনতে হবে = গড় দৈনিক বিক্রি × কত দিনের মাল (কমপক্ষে reorder level) − স্টক − আসার পথে (draft PO-ও ধরে, দুবার বানানো ঠেকাতে)।
     *
     * ওষুধে (মডিউল pharmacy) পুরো পাতায় গোল করা, আর আগে কেনা না থাকলে ওষুধে লেখা সাপ্লায়ার।
     *
     * @return Collection<string, array{key:string, name:string, sku:?string, stock:float, level:float, sold:float, incoming:float, qty:float, cost:float, supplier_id:?int, unit:?string, company:?string}>
     */
    public function suggestions(): Collection
    {
        $products = StockLevels::lowQuery()->whereNull('vendor_id')->with('variants')->get(); // মার্কেটপ্লেসের ভেন্ডরের পণ্য দোকান কেনে না
        if ($products->isEmpty()) {
            return collect();
        }
        $ids = $products->pluck('id');
        $key = fn ($r) => $r->product_id.'-'.(int) $r->product_variant_id;
        $sold = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->whereNull('o.deleted_at')->whereNotIn('o.status', DashboardData::LOST)
            ->where('o.created_at', '>=', now()->subDays(self::SALES_DAYS))->whereIn('i.product_id', $ids)
            ->groupBy('i.product_id', 'i.product_variant_id')->selectRaw('i.product_id, i.product_variant_id, sum(i.qty) q')->get()->mapWithKeys(fn ($r) => [$key($r) => (float) $r->q]);
        $incoming = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->whereIn('o.status', [PurchaseOrder::DRAFT, ...PurchaseOrder::INCOMING])->whereIn('i.product_id', $ids)->groupBy('i.product_id', 'i.product_variant_id')
            ->selectRaw('i.product_id, i.product_variant_id, sum(greatest(i.qty - i.received_qty, 0)) q')->get()->mapWithKeys(fn ($r) => [$key($r) => (float) $r->q]);
        // Receive না হওয়া পুরনো ধরনের purchase-ও আসার পথে
        DB::table('purchase_items as i')->join('purchases as o', 'o.id', '=', 'i.purchase_id')->where('o.status', Purchase::ORDERED)->whereIn('i.product_id', $ids)
            ->groupBy('i.product_id', 'i.product_variant_id')->selectRaw('i.product_id, i.product_variant_id, sum(i.qty) q')->get()
            ->each(fn ($r) => $incoming->put($key($r), (float) $incoming->get($key($r), 0) + (float) $r->q));
        $supplier = DB::table('purchase_items as i')->join('purchases as p', 'p.id', '=', 'i.purchase_id')->where('p.status', Purchase::RECEIVED)->whereNotNull('p.supplier_id')
            ->whereIn('i.product_id', $ids)->orderBy('p.purchase_date')->orderBy('p.id')->pluck('p.supplier_id', 'i.product_id');
        $days = $this->stockDays();
        $med = \App\Services\Pharmacy\Pharmacy::of($ids);
        $out = collect();
        foreach ($products as $p) {
            $level = (float) ($p->reorder_level ?? StockLevels::LOW);
            $rows = $p->has_variants ? $p->variants->filter(fn (ProductVariant $v) => Qty::of($v->stock) <= $level) : collect([null]);
            foreach ($rows as $v) {
                $k = $p->id.'-'.($v?->id ?? 0);
                $stock = Qty::of($v ? $v->stock : $p->stock);
                $s = (float) $sold->get($k, 0);
                $in = (float) $incoming->get($k, 0);
                $need = max($s / self::SALES_DAYS * $days, $level) - $stock - $in;
                $need = Qty::weighed($p) ? ceil($need * 10 - 1e-6) / 10 : ceil($need - 1e-6);
                if ($need <= 0) {
                    continue;
                }
                $m = $med->get($p->id);
                $need = $m ? ceil($need / $m->strip_size) * $m->strip_size : $need;
                $out->put($k, ['key' => $k, 'name' => $p->getTranslation('name', 'en').($v ? ' — '.$v->label() : ''), 'sku' => $v?->sku ?: $p->sku, 'stock' => $stock, 'level' => $level,
                    'sold' => $s, 'incoming' => $in, 'qty' => (float) $need, 'cost' => (float) ($p->cost_price ?? 0), 'supplier_id' => $supplier->get($p->id) ?? $m?->supplier_id, 'unit' => $p->unit, 'company' => $m?->company]);
            }
        }

        return $out->sortBy([['supplier_id', 'desc'], ['name', 'asc']]);
    }

    /**
     * বাছাই করা সারি → সাপ্লায়ার ধরে একটা করে Draft PO।
     *
     * @param  array<string, array{qty:float|string, supplier_id:int|string|null}>  $picked  suggestions()-এর key => ...
     * @return Collection<int, PurchaseOrder>
     */
    public function draftFrom(array $picked, ?User $by): Collection
    {
        $all = $this->suggestions();
        $groups = [];
        foreach ($picked as $k => $r) {
            if (! ($s = $all->get($k))) {
                continue; // এর মধ্যে মাল এসে গেছে বা PO হয়ে গেছে
            }
            if (empty($r['supplier_id'])) {
                throw new RuntimeException($s['name'].': choose a supplier.');
            }
            [$pid, $vid] = array_map('intval', explode('-', $k));
            $groups[(int) $r['supplier_id']][] = ['product_id' => $pid, 'variant_id' => $vid ?: null, 'qty' => (float) $r['qty'], 'unit_cost' => $s['cost']];
        }
        if (! $groups) {
            throw new RuntimeException('Choose at least one product.');
        }

        return DB::transaction(fn () => collect($groups)->map(fn ($items, $sid) => $this->save(null, ['supplier_id' => $sid, 'items' => $items], $by))->values());
    }
}
