<?php

namespace App\Services\Inventory;

use App\Models\ProductSerial;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Serial\Serials;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * সাপ্লায়ারকে মাল ফেরত (v1.36.0, মালিক 2026-12-22)।
 * - শুধু Received পারচেজ; প্রতিটা লাইনে কেনা পরিমাণ − আগে ফেরত দেয়া পর্যন্ত।
 * - স্টক বের হয় (লেজারে supplier_return), সিরিয়ালের পণ্যে কোন পিসগুলো গেল তা বাছতে হয় (স্ট্যাটাস returned_supplier)।
 * - দাম = landed কেনা দাম (unit_cost × total/subtotal, গ্রহণের মতো) × পরিমাণ → পারচেজের returned_amount বাড়ে, তাই সাপ্লায়ারের বাকি কমে।
 * - বিল আগেই শোধ থাকলে (ফেরতের দাম > বাকি) বাড়তিটা সাপ্লায়ার টাকা ফেরত দেয় → refund_amount, কোন হিসাবে ঢুকল।
 * - হিসাব: Supplier payable / Inventory (ফেরতের দাম); টাকা ফেরত হলে Cash-Bank / Supplier payable।
 */
class PurchaseReturnService
{
    public function __construct(private StockService $stock) {}

    /** তালিকার কোয়েরিতে: প্রতিটা পারচেজে এখনো কত মাল ফেরত দেয়া যায় (`returnable_qty`), returnable()-এর যোগফল */
    public static function addReturnableQty(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        $bought = DB::table('purchase_items as pi')->whereColumn('pi.purchase_id', 'purchases.id')->whereNotNull('pi.product_id')->selectRaw('coalesce(sum(pi.qty), 0)');
        $back = DB::table('purchase_return_items as ri')->join('purchase_items as pi', 'pi.id', '=', 'ri.purchase_item_id')
            ->whereColumn('pi.purchase_id', 'purchases.id')->whereNotNull('pi.product_id')->selectRaw('coalesce(sum(ri.qty), 0)');
        if ($q->getQuery()->columns === null) {
            $q->select('purchases.*');
        }

        return $q->selectRaw('('.$bought->toSql().') - ('.$back->toSql().') as returnable_qty');
    }

    /** "Return to supplier" বাটন দেখাবে কিনা (তালিকায় আগেই গোনা থাকলে আলাদা query লাগে না) */
    public function canReturn(Purchase $p): bool
    {
        if ($p->status !== Purchase::RECEIVED) {
            return false;
        }

        return array_key_exists('returnable_qty', $p->getAttributes()) ? (float) $p->getAttribute('returnable_qty') > 0.0005 : $this->returnable($p) !== [];
    }

    /** লাইন → এখনো কতটা ফেরত দেয়া যায় */
    public function returnable(Purchase $p): array
    {
        if ($p->status !== Purchase::RECEIVED) {
            return [];
        }
        $done = PurchaseReturnItem::whereIn('purchase_return_id', PurchaseReturn::where('purchase_id', $p->id)->pluck('id'))
            ->selectRaw('purchase_item_id, sum(qty) q')->groupBy('purchase_item_id')->pluck('q', 'purchase_item_id');
        $out = [];
        foreach ($p->items()->whereNotNull('product_id')->get() as $i) {
            $left = Qty::of((float) $i->qty - (float) ($done[$i->id] ?? 0));
            if ($left > 0.0005) {
                $out[$i->id] = $left;
            }
        }

        return $out;
    }

    /** সিরিয়ালের পণ্যে এই লাইনের কোন পিসগুলো এখনো গুদামে আছে (ফেরতের জন্য বাছাই) */
    public function serialOptions(Purchase $p, PurchaseItem $item): array
    {
        if (! Serials::tracked($item->product_id)) {
            return [];
        }

        return Serials::q()->where('product_id', $item->product_id)->where('purchase_id', $p->id)
            ->when($item->product_variant_id, fn ($q) => $q->where('product_variant_id', $item->product_variant_id))
            ->where('status', ProductSerial::IN_STOCK)->orderBy('serial')->pluck('serial', 'serial')->all();
    }

    /**
     * @param  array<int, array{purchase_item_id:int, qty:float, serials?:array}>  $lines
     */
    public function create(Purchase $p, array $lines, ?string $reason = null, ?int $refundAccountId = null, ?User $by = null, ?string $date = null): PurchaseReturn
    {
        return DB::transaction(function () use ($p, $lines, $reason, $refundAccountId, $by, $date) {
            $p = Purchase::withoutGlobalScope('branch')->lockForUpdate()->findOrFail($p->id);
            if ($p->status !== Purchase::RECEIVED) {
                throw new RuntimeException('Only a received purchase can be returned.');
            }
            $left = $this->returnable($p);
            $items = $p->items()->get()->keyBy('id');
            $whId = $p->warehouse_id ?: $this->stock->defaultWarehouse()->id;

            $clean = [];
            foreach ($lines as $l) {
                $qty = Qty::of((float) ($l['qty'] ?? 0));
                $id = (int) ($l['purchase_item_id'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                $item = $items->get($id);
                if (! $item || ! isset($left[$id])) {
                    throw new RuntimeException('This item cannot be returned.');
                }
                if ($qty > $left[$id] + 0.0005) {
                    throw new RuntimeException($item->description.': at most '.Qty::fmt($left[$id]).' can be returned.');
                }
                $variantId = $item->product_variant_id;
                $has = $this->stock->qtyIn($whId, $item->product_id, $variantId);
                if ($has + 0.0005 < $qty) {
                    throw new RuntimeException($item->description.': only '.Qty::fmt($has).' in stock.');
                }
                $codes = [];
                if (Serials::tracked($item->product_id)) {
                    $codes = array_values(array_unique(array_filter(array_map('trim', (array) ($l['serials'] ?? [])))));
                    if (count($codes) !== (int) round($qty)) {
                        throw new RuntimeException($item->description.': pick '.(int) round($qty).' serial numbers.');
                    }
                    $found = Serials::q()->where('product_id', $item->product_id)->whereIn('serial', $codes)
                        ->where('status', ProductSerial::IN_STOCK)->count();
                    if ($found !== count($codes)) {
                        throw new RuntimeException($item->description.': some serial numbers are not in stock.');
                    }
                }
                $clean[] = compact('item', 'qty', 'codes', 'variantId');
            }
            if ($clean === []) {
                throw new RuntimeException('Enter the quantity to return.');
            }

            // গ্রহণের সময়ের landed দাম (StockService::receivePurchase-এর মতো: unit_cost × total/subtotal) — বইয়ে Inventory সেই দামেই উঠেছিল
            $factor = (float) $p->subtotal > 0 ? (float) $p->total / (float) $p->subtotal : 1.0;
            foreach ($clean as $k => $c) {
                $clean[$k]['cost'] = round($c['item']->eachCost() * $factor, 2);
            }
            $amount = round(collect($clean)->sum(fn ($c) => $c['qty'] * $c['cost']), 2);
            $dueBefore = $p->due();
            $refund = round(max(0, $amount - $dueBefore), 2);

            $r = PurchaseReturn::create([
                'return_no' => PurchaseReturn::nextNumber(), 'purchase_id' => $p->id, 'supplier_id' => $p->supplier_id, 'warehouse_id' => $whId,
                'return_date' => $date ?? now()->toDateString(), 'amount' => $amount, 'refund_amount' => $refund,
                'refund_account_id' => $refund > 0 ? ($refundAccountId ?: null) : null,
                'reason' => $reason ? mb_substr(trim($reason), 0, 255) : null, 'created_by' => $by?->id,
            ]);
            foreach ($clean as $c) {
                $item = $c['item'];
                PurchaseReturnItem::create([
                    'purchase_return_id' => $r->id, 'purchase_item_id' => $item->id, 'product_id' => $item->product_id,
                    'product_variant_id' => $c['variantId'], 'description' => $item->description, 'qty' => $c['qty'],
                    'unit_cost' => $c['cost'], 'line_total' => round($c['qty'] * $c['cost'], 2),
                    'serials' => $c['codes'] ?: null,
                ]);
                $this->stock->move($item->product_id, $c['variantId'], $whId, -$c['qty'], 'supplier_return', $r, $c['cost'],
                    'Returned to supplier '.$r->return_no);
                foreach ($c['codes'] as $code) {
                    $s = Serials::q()->where('product_id', $item->product_id)->where('serial', $code)->where('status', ProductSerial::IN_STOCK)->first();
                    $s->forceFill(['status' => ProductSerial::RETURNED_SUPPLIER])->save();
                    app(Serials::class)->log($s, 'supplier_return', $r->return_no.' — '.$p->purchase_no, $r, $by?->id);
                }
            }
            $p->forceFill(['returned_amount' => round((float) $p->returned_amount + $amount, 2)])->save();
            app(AutoPoster::class)->purchaseReturned($r->load('supplier', 'purchase'));

            return $r;
        });
    }
}
