<?php

namespace App\Services\Order;

use App\Models\Coupon;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Settings\SettingsRepository;
use App\Support\Qty;
use Illuminate\Support\Collection;

/**
 * কার্ট/চেকআউটের সব হিসাব — একমাত্র জায়গা যেখানে দাম ঠিক হয়।
 * ক্লায়েন্টের পাঠানো দাম কখনো ব্যবহার হয় না; শুধু product_id, variant_id, qty।
 */
class PriceCalculator
{
    public const MAX_QTY_PER_LINE = 20;

    // হোম ডেলিভারির সেটিং (plan.md §১৪.ঘ-ঘ) — অ্যাডমিন থেকে টাকা, ফাঁকা = বন্ধ
    public const MIN_ORDER = 'delivery.min_order';          // ওয়েবসাইটের অর্ডারে সর্বনিম্ন সাবটোটাল

    public const FREE_OVER = 'delivery.free_over';          // সাবটোটাল এর সমান/বেশি হলে ডেলিভারি চার্জ ০

    public const ROUND_DOWN = 'sales.round_down_total';     // মোট বিলের পয়সা বাদ (ওজনের পণ্যে ৳93.75 → ৳93)

    /**
     * @param  array<int, array{product_id:int, variant_id?:int|null, qty:int}>  $items
     * @param  bool  $lock  চেকআউটের transaction-এর ভেতরে true (স্টক row lock)
     * @param  array<string, array{unit_price:float, line_total?:float}>  $overrides
     *         সার্ভার-সাইড দাম (ল্যান্ডিং পেজের অফার/প্যাকেজ), key "{product_id}-{variant_id|0}"।
     *         কখনো ক্লায়েন্টের ইনপুট থেকে আসবে না।
     * @param  int|null  $mrpWarehouse  ফার্মেসি: এই গুদামের ব্যাচের MRP ধরে দাম (কখনো MRP-র বেশি নয়)
     * @param  float  $memberPercent  মেম্বারের ছাড় (মডিউল membership): শুধু সাধারণ দামের লাইনে, কুপন না থাকলে
     * @param  bool  $freeDelivery  ল্যান্ডিং পেজের ফ্রি ডেলিভারি অফার
     * @param  bool  $online  ওয়েবসাইটের কাস্টমার: ওজনের পণ্যের সর্বনিম্ন/ধাপ আর সর্বনিম্ন অর্ডার যাচাই হয়
     */
    public function quote(array $items, ?int $zoneId, ?string $couponCode = null, ?string $phone = null, bool $lock = false, array $overrides = [], bool $freeDelivery = false,
        int $maxQty = self::MAX_QTY_PER_LINE, float $extraDiscount = 0, bool $online = false, ?array $warehouses = null, bool $wholesale = false, ?\App\Models\CustomerGroup $group = null, ?string $offers = null, ?int $mrpWarehouse = null, float $memberPercent = 0): array
    {
        // Offers (মডিউল offers): 'web' | 'pos' — কোথা থেকে অর্ডার; null = অফার নয় (ল্যান্ডিং পেজ, পুরনো ডাক)
        $offerSvc = $offers && \App\Services\Marketing\Offers::on() ? app(\App\Services\Marketing\Offers::class) : null;
        $items = $this->mergeDuplicates($items);
        $productIds = array_unique(array_column($items, 'product_id'));
        $variantIds = array_filter(array_unique(array_map(fn ($i) => $i['variant_id'] ?? null, $items)));

        $pq = Product::query()->visible()->with('mainImage')->whereIn('id', $productIds);
        $vq = ProductVariant::query()->whereIn('id', $variantIds ?: [0]);
        if ($lock) {
            $pq->lockForUpdate();
            $vq->lockForUpdate();
        }
        /** @var Collection<int, Product> $products */
        $products = $pq->get()->keyBy('id');
        /** @var Collection<int, ProductVariant> $variants */
        $variants = $vq->get()->keyBy('id');
        // Multi-branch: শুধু এই গুদামগুলোর স্টক দেখে (অনলাইন → Online গুদাম, শাখা → শাখার গুদাম); null = মোট স্টক।
        // প্রোডাক্টের lock-এর পরে পড়া হয় (lock-সহ, তাই সর্বশেষ commit করা স্টক) — নইলে একসাথে দুই অর্ডারে পুরনো স্টক দেখে oversell হতো।
        $whStock = $warehouses === null ? null : \App\Models\WarehouseStock::whereIn('warehouse_id', $warehouses ?: [0])->whereIn('product_id', $productIds ?: [0])
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get(['product_id', 'vkey', 'qty'])->groupBy(fn ($r) => $r->product_id.':'.$r->vkey)->map(fn ($g) => (float) $g->sum('qty'));

        $lines = [];
        $errors = [];
        $subtotal = 0.0;
        $requireAdvance = false;
        $preorder = false;
        $usedWholesale = false;

        foreach ($items as $k => $item) {
            $product = $products->get($item['product_id']);
            // পিসে পূর্ণসংখ্যা, ওজনের পণ্যে ৩ ঘর দশমিক (plan.md §১৪.ঙ-ক)
            $qty = Qty::weighed($product)
                ? max(0.001, min($maxQty, Qty::of($item['qty'])))
                : max(1, min($maxQty, Qty::forProduct($product, $item['qty'])));
            $variantId = $item['variant_id'] ?? null;

            if (! $product) {
                $errors["items.$k"] = __('checkout.product_unavailable');
                $lines[] = ['product_id' => $item['product_id'], 'variant_id' => $variantId, 'available' => false, 'qty' => $qty];

                continue;
            }

            $variant = null;
            if ($product->has_variants) {
                $variant = $variantId ? $variants->get($variantId) : null;
                if (! $variant || $variant->product_id !== $product->id) {
                    $errors["items.$k"] = __('checkout.choose_variant', ['name' => $product->name]);
                    $lines[] = ['product_id' => $product->id, 'variant_id' => $variantId, 'available' => false, 'qty' => $qty, 'name' => $product->name];

                    continue;
                }
                $variant->setRelation('product', $product);
            }

            $stock = $whStock === null
                ? Qty::of($variant ? $variant->stock : $product->stock)
                : Qty::of(max(0, $whStock[$product->id.':'.($variant?->id ?? 0)] ?? 0));
            $unitLabel = $product->unitLabel();
            if ($online && $product->isWeighed()) {
                $min = (float) ($product->qty_min ?: 0);
                $step = (float) ($product->qty_step ?: 0);
                if ($min > 0 && $qty + 0.0005 < $min) {
                    $errors["items.$k"] = __('checkout.min_qty', ['name' => $product->name, 'n' => Qty::label($min, $unitLabel)]);
                } elseif ($step > 0 && abs($qty / $step - round($qty / $step)) > 0.001) {
                    $errors["items.$k"] = __('checkout.qty_step', ['name' => $product->name, 'n' => Qty::label($step, $unitLabel)]);
                }
            }
            $unit = $variant ? $variant->effectivePrice() : $product->effectivePrice();
            // ডিলারের দাম (মডিউল wholesale) — কে পাবে তা ঠিক করে ডাকার জায়গা (Wholesale::forOrder / dealerForUser / dealerByPhone)
            $retailUnit = $unit;
            $dealer = $wholesale ? \App\Services\Wholesale\Wholesale::unitPrice($product, $variant, $qty, $unit) : null;
            if ($dealer !== null) {
                $unit = $dealer;
                $usedWholesale = true;
            }
            // কাস্টমার গ্রুপের দাম (v1.37.0, শুধু দোকানের বিক্রি) — ডিলারের দাম থাকলে সেটাই
            $groupUnit = $dealer === null && $group ? app(\App\Services\Sales\GroupPricing::class)->unitPrice($group, $product, $variant, $unit) : null;
            if ($groupUnit !== null) {
                $unit = $groupUnit;
            }
            $ov = $overrides[$product->id.'-'.($variant?->id ?? 0)] ?? null;
            // Flash sale: লাইনের দামই কমে (ডিলার/গ্রুপ/ল্যান্ডিংয়ের দামে নয়)
            $flash = $offerSvc && $dealer === null && $groupUnit === null && ! $ov ? $offerSvc->flashFor($product, $variant, $qty, $unit, $offers) : null;
            $flashWas = $unit;
            if ($flash) {
                $unit = $flash['price'];
            }
            $lineTotal = round($unit * $qty, 2);
            if ($ov) {
                $unit = (float) $ov['unit_price'];
                $lineTotal = round((float) ($ov['line_total'] ?? $unit * $qty), 2);
            }

            // ফার্মেসি: ব্যাচের MRP। ডিলার, গ্রুপ বা flash-এর দাম থাকলে সেটা, কিন্তু MRP-র বেশি নয়
            if ($mrpWarehouse && ! $ov) {
                $list = (float) ($variant ? ($variant->price ?? $product->price) : $product->price);
                $mrpTotal = app(\App\Services\Pharmacy\Pharmacy::class)->mrpTotal($product->id, $variant?->id, (float) $qty, $mrpWarehouse, $list);
                if ($mrpTotal !== null) {
                    $sale = $list > 0 && $retailUnit < $list ? $retailUnit / $list : 1; // পণ্যে "Sale price" থাকলে একই হারে কম
                    $lineTotal = $dealer === null && $groupUnit === null && ! $flash ? round($mrpTotal * $sale, 2) : min($lineTotal, $mrpTotal);
                    $unit = round($lineTotal / $qty, 2);
                }
            }

            // Pre-order (মডিউল preorder): স্টক কম হলেও নেয়া যায় — লাইনে চিহ্ন, অর্ডারে is_preorder
            $isPre = $stock + 0.0005 < $qty && PreOrders::allows($product);
            $preorder = $preorder || $isPre;
            if ($stock + 0.0005 < $qty && ! $isPre) {
                $errors["items.$k"] = $stock > 0
                    ? __('checkout.only_left', ['name' => $product->name, 'n' => Qty::label($stock, $unitLabel)])
                    : __('checkout.out_of_stock', ['name' => $product->name]);
            }

            $requireAdvance = $requireAdvance || $product->require_advance;
            $subtotal += $lineTotal;
            $lines[] = [
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $variant?->sku ?: $product->sku,
                'variant_label' => $variant ? collect($variant->options)->filter()->implode(' / ') : null,
                'image' => $product->mainImage ? \Storage::disk('public')->url($product->mainImage->path) : null,
                'unit_price' => $unit,
                'qty' => $qty,
                'unit' => $unitLabel,
                'weighed' => $product->isWeighed(),
                'qty_min' => $product->isWeighed() ? ($product->qty_min ?: null) : null,
                'qty_step' => $product->isWeighed() ? ($product->qty_step ?: null) : null,
                'line_total' => $lineTotal,
                'stock' => $stock,
                'available' => $isPre || $stock + 0.0005 >= $qty,
                'preorder' => $isPre ? ['ships_on' => $product->preorder_ships_on?->toDateString()] : null,
                'wholesale' => $dealer !== null && ! $ov,
                'retail_price' => ($dealer !== null || $groupUnit !== null) && ! $ov ? $retailUnit : null,
                'group_price' => $groupUnit !== null && ! $ov ? $group->name : null,
                'override' => (bool) $ov,
                'offer_id' => $flash ? $flash['offer']->id : null,
                'offer_name' => $flash ? $flash['offer']->name : null,
                'offer_saving' => $flash ? round(($flashWas - $unit) * $qty, 2) : 0.0,
                'flash_was' => $flash ? $flashWas : null,
            ];
        }

        $subtotal = round($subtotal, 2);
        // BOGO / Combo ছাড় আর ফ্রি গিফট
        $offer = $offerSvc && $lines && ! $errors ? $offerSvc->apply($lines, $subtotal, $offers) : ['discount' => 0.0, 'applied' => [], 'gifts' => [], 'no_coupon' => false];
        foreach ($offer['gifts'] as $g) {
            $lines[] = $g;
        }
        if ($offerSvc && ! $offer['applied']) {
            // কার্টে ভুল থাকলেও flash লাইনের নাম দেখানো
            $offer['applied'] = collect($lines)->filter(fn ($l) => ! empty($l['offer_id']))->groupBy('offer_id')
                ->map(fn ($g) => ['id' => (int) $g->first()['offer_id'], 'name' => $g->first()['offer_name'], 'type' => 'flash', 'saving' => round($g->sum('offer_saving'), 2)])->values()->all();
        }

        $settings = app(SettingsRepository::class);
        $minOrder = (float) $settings->get(self::MIN_ORDER, 0);
        if ($wholesale && \App\Services\Wholesale\Wholesale::minOrder() > 0) {
            $minOrder = \App\Services\Wholesale\Wholesale::minOrder(); // ডিলারের সর্বনিম্ন অর্ডার
        }
        $freeOver = (float) $settings->get(self::FREE_OVER, 0);
        // ফ্রি ডেলিভারি: সাবটোটাল সীমা ছুঁলে (ডেলিভারির সব অর্ডারে)
        $freeByAmount = $freeOver > 0 && $subtotal + 0.001 >= $freeOver;

        $zone = $zoneId ? DeliveryZone::active()->find($zoneId) : null;
        $delivery = $zone && ! $freeDelivery && ! $freeByAmount ? $zone->chargeFor($subtotal) : 0.0;

        // সর্বনিম্ন অর্ডার: শুধু ওয়েবসাইটের কাস্টমারের অর্ডারে
        if ($online && $minOrder > 0 && $lines && $subtotal + 0.001 < $minOrder) {
            $errors['min_order'] = __('checkout.min_order', ['amount' => number_format($minOrder), 'more' => number_format($minOrder - $subtotal, 2)]);
        }

        if ($couponCode && $offer['no_coupon']) {
            [$coupon, $discount, $couponMessage] = [null, 0.0, 'Coupons cannot be used with this offer.'];
        } else {
            // কুপন বসে অফারের পরের দামে
            [$coupon, $discount, $couponMessage] = $this->applyCoupon($couponCode, max(0, $subtotal - $offer['discount']), $phone, $lock);
        }
        // মেম্বারের ছাড়: ডিলার, গ্রুপ, ল্যান্ডিং বা অফারের দাম লাগা মালে নয়; কুপন থাকলেও নয় (একই সুবিধা দুবার নয়)
        $member = 0.0;
        if ($memberPercent > 0 && ! $coupon) {
            $plain = collect($lines)->filter(fn ($l) => isset($l['line_total']) && empty($l['offer_id']) && empty($l['wholesale']) && empty($l['group_price']) && empty($l['override']) && empty($l['gift']))->sum('line_total');
            $member = round(min($plain, $offer['plain'] ?? $plain) * min(100, $memberPercent) / 100, 2);
        }
        // POS: ক্যাশিয়ারের দেয়া ছাড় (সার্ভারে সীমা যাচাই হয় PosService-এ)
        $discount = round(min($subtotal, $offer['discount'] + $discount + $member + max(0, $extraDiscount)), 2);
        if ($couponCode && ! $coupon) {
            $errors['coupon'] = $couponMessage;
        }

        // VAT (ফেজ ১০): দাম VAT-সহ হলে মোট বদলায় না, নইলে যোগ হয়
        [$vat, $vatInclusive] = app(\App\Services\Accounting\Vat::class)->on(max(0, $subtotal - $discount));
        $total = round(max(0, $subtotal - $discount) + $delivery + ($vatInclusive ? 0 : $vat), 2);
        // পয়সা বাদ (সেটিং চালু থাকলে): বাদ যাওয়া অংশ ছাড় হিসেবে ধরা হয়, তাই হিসাবের খাতা মেলে
        if ((bool) $settings->get(self::ROUND_DOWN, false) && $total - floor($total) > 0.004) {
            $cut = round($total - floor($total), 2);
            $discount = round($discount + $cut, 2);
            $total = round($total - $cut, 2);
        }

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'delivery_charge' => $delivery,
            'discount' => $discount,
            'vat' => $vat,
            'vat_inclusive' => $vatInclusive,
            'total' => $total,
            'zone' => $zone,
            'coupon' => $coupon,
            'coupon_message' => $couponMessage,
            'offer_discount' => $offer['discount'],
            'offers' => $offer['applied'],
            'member_discount' => $member,
            'require_advance' => $requireAdvance || ($preorder && PreOrders::advance()),
            'preorder' => $preorder,
            'wholesale' => $usedWholesale,
            'dealer' => $wholesale,
            'min_order' => $minOrder > 0 ? $minOrder : null,
            'min_order_short' => $minOrder > 0 && $subtotal < $minOrder ? round($minOrder - $subtotal, 2) : 0.0,
            'free_delivery_over' => $freeOver > 0 ? $freeOver : null,
            'free_delivery_short' => $freeOver > 0 && ! $freeByAmount ? round($freeOver - $subtotal, 2) : 0.0,
            'errors' => $errors,
        ];
    }

    /** একই প্রোডাক্ট+ভ্যারিয়েন্ট দুবার এলে এক লাইনে যোগ */
    private function mergeDuplicates(array $items): array
    {
        $merged = [];
        foreach ($items as $i) {
            $key = (int) $i['product_id'].'-'.(int) ($i['variant_id'] ?? 0);
            if (isset($merged[$key])) {
                $merged[$key]['qty'] = Qty::of($merged[$key]['qty'] + Qty::of($i['qty']));
            } else {
                $merged[$key] = ['product_id' => (int) $i['product_id'], 'variant_id' => isset($i['variant_id']) ? (int) $i['variant_id'] : null, 'qty' => Qty::of($i['qty'])];
            }
        }

        return array_values($merged);
    }

    /** @return array{0: ?Coupon, 1: float, 2: ?string} */
    private function applyCoupon(?string $code, float $subtotal, ?string $phone, bool $lock = false): array
    {
        $code = $code ? mb_strtoupper(trim($code)) : null;
        if (! $code) {
            return [null, 0.0, null];
        }

        // চেকআউটের transaction-এ কুপনের row lock: একই কুপনের অর্ডার একটার পর একটা — জন-প্রতি সীমা গোনায় race নেই
        $c = Coupon::where('code', $code)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $now = now();

        $invalid = match (true) {
            ! $c || ! $c->is_active => __('checkout.coupon_invalid'),
            $c->starts_at && $c->starts_at->isAfter($now) => __('checkout.coupon_invalid'),
            $c->ends_at && $c->ends_at->isBefore($now) => __('checkout.coupon_expired'),
            $c->usage_limit !== null && $c->used_count >= $c->usage_limit => __('checkout.coupon_used_up'),
            $subtotal < (float) $c->min_order => __('checkout.coupon_min_order', ['amount' => number_format((float) $c->min_order)]),
            default => null,
        };

        if (! $invalid && $c->per_customer_limit && $phone) {
            // lock-সহ গোনা = সর্বশেষ commit করা অর্ডার (transaction-এর পুরনো snapshot নয়)
            $used = Order::withoutGlobalScope('branch')->where('coupon_id', $c->id)->where('phone', $phone)
                ->where('status', '!=', Order::CANCELLED)->when($lock, fn ($q) => $q->lockForUpdate())->count();
            if ($used >= $c->per_customer_limit) {
                $invalid = __('checkout.coupon_used_up');
            }
        }

        if ($invalid) {
            return [null, 0.0, $invalid];
        }

        return [$c, $c->discountFor($subtotal), null];
    }
}
