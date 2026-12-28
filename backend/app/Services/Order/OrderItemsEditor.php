<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Accounting\CostResolver;
use App\Services\Accounting\Vat;
use App\Services\Inventory\StockService;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * অর্ডারের পণ্য বদলানো (v1.32.1, মালিকের জরুরি অনুরোধ 2026-12-20): পরিমাণ, দাম, পণ্য যোগ/বাদ।
 * শুধু কুরিয়ারে যাওয়ার আগে (Pending / On hold / Confirmed)।
 * পুরনো লাইনের স্টক ফেরত → নতুন লাইনের স্টক কমে (লেজারসহ); subtotal, VAT, মোট, COD সার্ভারে আবার হিসাব;
 * আগে যা পরিশোধ হয়েছে (অগ্রিম/বিকাশ/ওয়ালেট) তা ঠিক থাকে। ইতিহাসে কী বদলেছে লেখা থাকে।
 */
class OrderItemsEditor
{
    public const EDITABLE = [Order::PENDING, Order::ON_HOLD, Order::CONFIRMED];

    public static function canEdit(Order $o): bool
    {
        // কুরিয়ারে পাঠালে অর্ডার Shipped হয় — তাই স্ট্যাটাসই যথেষ্ট
        return in_array($o->status, self::EDITABLE, true) && ! $o->stock_released;
    }

    /**
     * @param  array<int, array{product_id: int, variant_id?: ?int, qty: float|int|string, unit_price?: float|int|string|null}>  $lines
     */
    /**
     * Edit Order পাতা থেকে (v1.30.2): পণ্যের সাথে ছাড়, ডেলিভারি চার্জ, এলাকা একসাথে। null = আগেরটাই।
     * পণ্য না বদলালে স্টকে হাত দেয় না।
     */
    public function update(Order $order, array $lines, ?User $by = null, ?float $discount = null, ?float $delivery = null, ?int $zoneId = null): Order
    {
        $lines = array_values(array_filter($lines, fn ($l) => ! empty($l['product_id']) && (float) ($l['qty'] ?? 0) > 0));
        if (! $lines) {
            throw new RuntimeException('Add at least one product.');
        }

        return DB::transaction(function () use ($order, $lines, $by, $discount, $delivery, $zoneId) {
            /** @var Order $o */
            $o = Order::withoutGlobalScope('branch')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! self::canEdit($o)) {
                throw new RuntimeException('Products can be changed only before the order goes to the courier (Pending, On hold or Confirmed).');
            }
            $o->load('items');
            $before = $o->items->map(fn (OrderItem $i) => $i->product_name.($i->variant_label ? ' ('.$i->variant_label.')' : '').' ×'.Qty::fmt($i->qty).' @'.number_format((float) $i->unit_price, 2))->implode(', ');
            $paid = self::paid($o);

            if ($this->same($o, $lines)) {
                return $this->charges($o, (float) $o->subtotal, $paid, $discount, $delivery, $zoneId, $by, null);
            }

            $stock = app(StockService::class);
            $stock->unsellOrder($o, 'sale_cancel');
            app(\App\Services\Marketing\Offers::class)->release($o, totals: false); // flash-এর লাইন মুছছে: গোনা পরিমাণ ফেরত
            $o->items()->delete();

            $subtotal = 0.0;
            foreach ($lines as $l) {
                $p = Product::withTrashed()->with('variants')->find((int) $l['product_id']);
                if (! $p) {
                    throw new RuntimeException('Product not found.');
                }
                $v = null;
                if (! empty($l['variant_id'])) {
                    $v = ProductVariant::where('product_id', $p->id)->find((int) $l['variant_id']);
                    if (! $v) {
                        throw new RuntimeException('Size/colour not found for '.$p->getTranslation('name', 'en').'.');
                    }
                } elseif ($p->has_variants && $p->variants->isNotEmpty()) {
                    throw new RuntimeException('Choose a size/colour for '.$p->getTranslation('name', 'en').'.');
                }
                $qty = Qty::of((float) $l['qty']);
                if (! $p->sold_by_weight && abs($qty - round($qty)) > 0.0005) {
                    throw new RuntimeException('Quantity must be a whole number for '.$p->getTranslation('name', 'en').'.');
                }
                $default = (float) ($v ? ($v->sale_price ?: $v->price ?: $p->sale_price ?: $p->price) : ($p->sale_price ?: $p->price));
                $price = isset($l['unit_price']) && $l['unit_price'] !== '' && $l['unit_price'] !== null ? round(max(0, (float) $l['unit_price']), 2) : $default;
                $lineTotal = round($price * $qty, 2);
                $subtotal += $lineTotal;
                $o->items()->create([
                    'product_id' => $p->id, 'product_variant_id' => $v?->id, 'vendor_id' => $p->vendor_id,
                    'product_name' => $p->name,
                    'variant_label' => $v?->label(), 'sku' => $v?->sku ?: $p->sku,
                    'unit_price' => $price, 'unit_cost' => CostResolver::unitCost($p->id, $v?->id),
                    'qty' => $qty, 'unit' => $p->sold_by_weight ? $p->unit : null, 'line_total' => $lineTotal,
                ]);
            }
            $stock->sellOrder($o->load('items'));

            $after = $o->items->map(fn (OrderItem $i) => $i->product_name.($i->variant_label ? ' ('.$i->variant_label.')' : '').' ×'.Qty::fmt($i->qty).' @'.number_format((float) $i->unit_price, 2))->implode(', ');

            return $this->charges($o, round($subtotal, 2), $paid, $discount, $delivery, $zoneId, $by, 'Products changed. Before: '.$before.'. Now: '.$after.'.');
        });
    }

    /** পুরনো/ইমপোর্ট করা অর্ডারে পণ্যের লিংক নেই বা পণ্য মুছে গেছে — তখন পণ্যের তালিকা বদলানো যায় না (চার্জ যায়) */
    public static function linesEditable(Order $o): bool
    {
        $ids = $o->items->pluck('product_id');

        return $ids->isNotEmpty() && ! $ids->contains(null)
            && Product::withTrashed()->whereIn('id', $ids->unique())->count() === $ids->unique()->count();
    }

    /** শুধু ছাড়/ডেলিভারি/এলাকা (পণ্য না ছুঁয়ে) */
    public function updateCharges(Order $order, ?User $by, ?float $discount, ?float $delivery, ?int $zoneId): Order
    {
        return DB::transaction(function () use ($order, $by, $discount, $delivery, $zoneId) {
            $o = Order::withoutGlobalScope('branch')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! self::canEdit($o)) {
                throw new RuntimeException('Charges can be changed only before the order goes to the courier.');
            }
            $paid = self::paid($o);

            return $this->charges($o, (float) $o->subtotal, $paid, $discount, $delivery, $zoneId, $by, null);
        });
    }

    /** অগ্রিম/বিকাশ/ওয়ালেটে পাওয়া টাকা — বদলাবে না। দাম কমে পাওয়া টাকার নিচে নামলেও পুরো টাকাটাই মনে থাকে */
    private static function paid(Order $o): float
    {
        return max(0, (float) $o->advance_paid, round((float) $o->total - (float) $o->cod_amount, 2));
    }

    /** লাইন আগের মতোই কিনা (পণ্য, সাইজ, পরিমাণ, দাম) */
    private function same(Order $o, array $lines): bool
    {
        $key = fn ($pid, $vid, $qty, $price) => $pid.'|'.($vid ?: 0).'|'.Qty::of((float) $qty).'|'.round((float) $price, 2);
        $old = $o->items->map(fn (OrderItem $i) => $key($i->product_id, $i->product_variant_id, $i->qty, $i->unit_price))->sort()->values()->all();
        $new = collect($lines)->map(fn ($l) => $key((int) $l['product_id'], $l['variant_id'] ?? null, $l['qty'],
            isset($l['unit_price']) && $l['unit_price'] !== '' && $l['unit_price'] !== null ? $l['unit_price'] : -1))->sort()->values()->all();

        return $old === $new;
    }

    /** subtotal, ছাড়, ডেলিভারি, VAT → মোট আর COD (সার্ভারে) */
    private function charges(Order $o, float $subtotal, float $paid, ?float $discount, ?float $delivery, ?int $zoneId, ?User $by, ?string $note): Order
    {
        if ($zoneId && $zoneId !== (int) $o->delivery_zone_id && ($z = \App\Models\DeliveryZone::find($zoneId))) {
            $o->delivery_zone_id = $z->id;
            $o->area_type = $z->area_type;
        }
        $deliveryCharge = $delivery !== null ? round(max(0, $delivery), 2) : (float) $o->delivery_charge;
        $disc = round(min(max(0, $discount ?? (float) $o->discount), $subtotal), 2);
        [$vat, $incl] = app(Vat::class)->on(max(0, $subtotal - $disc));
        $total = round($subtotal - $disc + $deliveryCharge + ($incl ? 0 : $vat), 2);
        $changed = $note !== null || abs($total - (float) $o->total) > 0.004 || abs($disc - (float) $o->discount) > 0.004 || abs($deliveryCharge - (float) $o->delivery_charge) > 0.004;
        $o->forceFill(['subtotal' => $subtotal, 'discount' => $disc, 'delivery_charge' => $deliveryCharge, 'vat_amount' => $vat,
            'total' => $total, 'cod_amount' => max(0, round($total - $paid, 2))]
            + ($paid > 0 ? ['payment_status' => $paid + 0.009 >= $total ? 'paid' : 'partial'] : []))->save();
        if ($changed) {
            $o->histories()->create(['from_status' => $o->status, 'to_status' => $o->status, 'changed_by' => $by?->id, 'source' => 'admin',
                'note' => mb_substr(($note ? $note.' ' : 'Charges changed. ').'Total ৳'.number_format($total, 2), 0, 1000)]);
        }

        return $o->fresh('items');
    }
}
