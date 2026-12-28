<?php

namespace App\Services\Marketing;

use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Order\CheckoutException;
use App\Support\Modules;
use Illuminate\Support\Collection;

/**
 * Offers (মডিউল `offers`, plan.md §১৪.ট-২, v1.44.0) — PriceCalculator থেকে ডাকা হয়, দাম সবসময় সার্ভারে।
 *
 * - Flash sale: লাইনের একক দামই কমে (সময় + কয়টা পর্যন্ত)। সেই লাইনে আর কোনো অফার নয়।
 * - Buy X get Y / Combo: ছাড়ের টাকা (অর্ডারের discount-এ, offer_discount আলাদা)। একই পিস দুই অফারে নয় —
 *   যে অফারে সবচেয়ে বেশি বাঁচে আগে সেটা (greedy), তারপর বাকি পিসে পরেরটা।
 * - Free gift: অফারের পরের সাবটোটাল ≥ সীমা হলে ৳0-এর লাইন (স্টক থাকলে)।
 * - ডিলার/কাস্টমার-গ্রুপের দাম আর ল্যান্ডিং পেজের দামে অফার নয়। কুপন বসে অফারের পরের দামে; অফারে allow_coupon বন্ধ থাকলে কুপন নয়।
 * - channel: 'web' (ওয়েবসাইট, ফোন/অ্যাডমিন অর্ডার) | 'pos' (POS, দোকানের বিক্রি)।
 */
class Offers
{
    public const MODULE = 'offers';

    /** @var array<string, Collection<int, Offer>> এক রিকোয়েস্টে একবার পড়া */
    private array $cache = [];

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    /** @return Collection<int, Offer> */
    public function running(string $channel): Collection
    {
        return $this->cache[$channel] ??= Offer::running()->orderBy('id')->get()->filter(fn (Offer $o) => $o->forChannel($channel))->values();
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /** Flash sale-এর দাম (এখনকার দামের চেয়ে কম আর সীমার মধ্যে হলে) */
    public function flashFor(Product $p, ?ProductVariant $v, float $qty, float $unit, string $channel): ?array
    {
        $best = null;
        foreach ($this->running($channel)->where('type', Offer::FLASH)->where('product_id', $p->id) as $o) {
            if ($o->product_variant_id && $o->product_variant_id !== $v?->id) {
                continue;
            }
            if ($o->limit_qty !== null && $o->sold_qty + $qty > $o->limit_qty + 0.0005) {
                continue; // বাকি পিসের চেয়ে বেশি চাইলে সাধারণ দাম
            }
            $price = $o->price !== null && $o->price > 0 ? (float) $o->price : round($unit * (1 - ((float) $o->percent) / 100), 2);
            if ($price > 0 && $price + 0.001 < $unit && (! $best || $price < $best['price'])) {
                $best = ['price' => $price, 'offer' => $o];
            }
        }

        return $best;
    }

    /** পণ্যের পাতা/তালিকার জন্য: এখন চলা flash sale (ভ্যারিয়েন্ট ছাড়া পুরো পণ্যে) */
    public function flashInfo(Product $p, string $channel = 'web'): ?array
    {
        if (! static::on()) {
            return null;
        }
        $f = $this->flashFor($p, null, 1, $p->effectivePrice(), $channel);
        if (! $f) {
            return null;
        }
        $o = $f['offer'];

        return ['price' => $f['price'], 'was' => $p->effectivePrice(), 'ends_at' => $o->ends_at?->toIso8601String(), 'name' => $o->name,
            'left' => $o->limit_qty !== null ? max(0, round($o->limit_qty - $o->sold_qty, 3)) : null];
    }

    /**
     * কার্টের লাইনগুলোতে BOGO/Combo/Gift বসানো।
     *
     * @param  array<int, array>  $lines  PriceCalculator-এর লাইন
     * @return array{discount: float, applied: array<int, array{id:int, name:string, type:string, saving:float}>, gifts: array<int, array>, no_coupon: bool, plain: float}
     */
    public function apply(array $lines, float $subtotal, string $channel): array
    {
        $running = $this->running($channel);
        $applied = [];
        $noCoupon = false;
        // flash লাইনের অফার আগেই বসেছে
        foreach ($lines as $l) {
            if (! empty($l['offer_id']) && ($o = $running->firstWhere('id', $l['offer_id']))) {
                $applied[$o->id] ??= ['id' => $o->id, 'name' => $o->name, 'type' => $o->type, 'saving' => 0.0];
                $applied[$o->id]['saving'] = round($applied[$o->id]['saving'] + (float) ($l['offer_saving'] ?? 0), 2);
                $noCoupon = $noCoupon || ! $o->allow_coupon;
            }
        }

        // প্রতি পণ্যে বাকি পিস (একক দাম ধরে) — অফার/ডিলার/গিফট লাইন বাদ
        $pool = [];
        foreach ($lines as $l) {
            if (empty($l['available']) || ! empty($l['offer_id']) || ! empty($l['gift']) || ! empty($l['wholesale']) || ! empty($l['group_price']) || ! empty($l['override'])) {
                continue;
            }
            $pool[$l['product_id']][] = ['unit' => (float) $l['unit_price'], 'qty' => (float) $l['qty']];
        }
        foreach ($pool as &$units) {
            usort($units, fn ($a, $b) => $a['unit'] <=> $b['unit']);
        }
        unset($units);

        $discount = 0.0;
        $candidates = $running->whereIn('type', [Offer::BOGO, Offer::COMBO])->values();
        for ($guard = 0; $guard < 50; $guard++) {
            $best = null;
            foreach ($candidates as $o) {
                $try = $pool;
                $saving = $this->evaluate($o, $try);
                if ($saving > 0.004 && (! $best || $saving > $best[1])) {
                    $best = [$o, $saving, $try];
                }
            }
            if (! $best) {
                break;
            }
            [$o, $saving, $pool] = $best;
            $discount += $saving;
            $applied[$o->id] ??= ['id' => $o->id, 'name' => $o->name, 'type' => $o->type, 'saving' => 0.0];
            $applied[$o->id]['saving'] = round($applied[$o->id]['saving'] + $saving, 2);
            $noCoupon = $noCoupon || ! $o->allow_coupon;
        }
        $discount = round(min($subtotal, $discount), 2);

        $plain = round(array_sum(array_map(fn ($units) => array_sum(array_map(fn ($u) => $u['unit'] * $u['qty'], $units)), $pool)), 2); // কোনো অফার লাগেনি (মেম্বারের ছাড় এতেই)

        // ফ্রি গিফট (অফারের পরের সাবটোটাল দেখে)
        $gifts = [];
        $after = $subtotal - $discount;
        foreach ($running->where('type', Offer::GIFT) as $o) {
            if (! $o->reward_product_id || $after + 0.001 < (float) $o->min_amount) {
                continue;
            }
            $p = Product::query()->visible()->with('mainImage')->find($o->reward_product_id);
            $qty = max(1, (float) ($o->get_qty ?: 1));
            // অনলাইনে শুধু Online গুদামের স্টক (চেকআউটও সেখান থেকেই নেয়), নইলে গিফটের জন্য অর্ডার আটকে যেত
            $have = $p ? (float) (\App\Support\Branches::onlineStock($p->id) ?? $p->stock) : 0.0;
            if (! $p || $p->has_variants || $have + 0.0005 < $qty) {
                continue;
            }
            $gifts[] = [
                'product_id' => $p->id, 'variant_id' => null, 'name' => $p->name, 'slug' => $p->slug, 'sku' => $p->sku, 'variant_label' => null,
                'image' => $p->mainImage ? \Storage::disk('public')->url($p->mainImage->path) : null,
                'unit_price' => 0.0, 'qty' => $qty, 'unit' => $p->unitLabel(), 'weighed' => $p->isWeighed(), 'qty_min' => null, 'qty_step' => null,
                'line_total' => 0.0, 'stock' => (float) $p->stock, 'available' => true, 'preorder' => null, 'wholesale' => false, 'retail_price' => null, 'group_price' => null,
                'gift' => true, 'offer_id' => $o->id, 'offer_name' => $o->name,
            ];
            $applied[$o->id] = ['id' => $o->id, 'name' => $o->name, 'type' => $o->type, 'saving' => round($p->effectivePrice() * $qty, 2)];
            $noCoupon = $noCoupon || ! $o->allow_coupon;
        }

        return ['discount' => $discount, 'applied' => array_values($applied), 'gifts' => $gifts, 'no_coupon' => $noCoupon, 'plain' => $plain];
    }

    /** একটা অফার বাকি পিসে যতবার বসে তার মোট বাঁচানো টাকা; $pool থেকে খরচ হওয়া পিস কমায় */
    private function evaluate(Offer $o, array &$pool): float
    {
        if ($o->type === Offer::BOGO) {
            $buyP = (int) $o->product_id;
            $getP = (int) ($o->reward_product_id ?: $o->product_id);
            $buy = max(1, (float) $o->buy_qty);
            $get = max(1, (float) ($o->get_qty ?: 1));
            $pct = min(100, max(0, (float) ($o->percent ?? 100))) / 100;
            if ($buyP === $getP) {
                $times = floor($this->qty($pool, $buyP) / ($buy + $get));
                if ($times < 1) {
                    return 0.0;
                }
                $value = $this->take($pool, $buyP, $times * $get, cheapest: true); // সবচেয়ে কম দামের পিস ফ্রি
                $this->take($pool, $buyP, $times * $buy);

                return round($value * $pct, 2);
            }
            $times = floor($this->qty($pool, $buyP) / $buy);
            $rewardQty = min($times * $get, $this->qty($pool, $getP));
            if ($times < 1 || $rewardQty <= 0) {
                return 0.0;
            }
            $this->take($pool, $buyP, ceil($rewardQty / $get) * $buy);

            return round($this->take($pool, $getP, $rewardQty, cheapest: true) * $pct, 2);
        }
        if ($o->type === Offer::COMBO) {
            $items = collect($o->items ?: [])->filter(fn ($i) => ! empty($i['product_id']) && (float) ($i['qty'] ?? 0) > 0);
            if ($items->count() < 1 || (float) $o->price <= 0) {
                return 0.0;
            }
            $times = $items->map(fn ($i) => floor($this->qty($pool, (int) $i['product_id']) / (float) $i['qty']))->min();
            if ($times < 1) {
                return 0.0;
            }
            $normal = 0.0;
            foreach ($items as $i) {
                $normal += $this->take($pool, (int) $i['product_id'], $times * (float) $i['qty'], cheapest: true);
            }

            return round(max(0, $normal - $times * (float) $o->price), 2);
        }

        return 0.0;
    }

    private function qty(array $pool, int $pid): float
    {
        return array_sum(array_column($pool[$pid] ?? [], 'qty'));
    }

    /** $n পিস বের করা; ফেরত = তাদের মোট দাম (cheapest = কম দামের আগে, নইলে বেশি দামের আগে) */
    private function take(array &$pool, int $pid, float $n, bool $cheapest = false): float
    {
        $value = 0.0;
        $units = $pool[$pid] ?? [];
        $order = $cheapest ? array_keys($units) : array_reverse(array_keys($units));
        foreach ($order as $k) {
            if ($n <= 0.0005) {
                break;
            }
            $use = min($n, $units[$k]['qty']);
            $value += $use * $units[$k]['unit'];
            $units[$k]['qty'] -= $use;
            $n -= $use;
        }
        $pool[$pid] = array_values(array_filter($units, fn ($u) => $u['qty'] > 0.0005));

        return $value;
    }

    /** অর্ডার সেভের সময় (transaction-এর ভেতরে): flash-এর বিক্রি গোনা (সীমা পার হলে অর্ডার আটকায়), অফারের হিসাব */
    public function record(Order $order, array $quote): void
    {
        foreach ($quote['lines'] as $l) {
            if (empty($l['offer_id']) || ! empty($l['gift'])) {
                continue;
            }
            $ok = Offer::whereKey($l['offer_id'])->where('type', Offer::FLASH)
                ->where(fn ($q) => $q->whereNull('limit_qty')->orWhereRaw('sold_qty + ? <= limit_qty + 0.0005', [(float) $l['qty']]))
                ->increment('sold_qty', (float) $l['qty']);
            if (! $ok) {
                throw new CheckoutException('items', 'The flash sale for '.$l['name'].' just sold out. Please try again.');
            }
        }
        foreach ($quote['offers'] ?? [] as $a) {
            Offer::whereKey($a['id'])->incrementEach(['orders_count' => 1, 'discount_given' => (float) $a['saving']]);
        }
        $this->flush(); // বিক্রি গোনা বদলেছে — পরের হিসাব নতুন করে পড়বে
    }

    /** অর্ডার বাতিল বা পণ্য বদলালে: flash-এর গোনা পরিমাণ ফেরত ($totals = অফারের অর্ডার/ছাড়ের হিসাবও) */
    public function release(Order $order, bool $totals = true): void
    {
        $n = 0;
        foreach ($order->loadMissing('items')->items->whereNotNull('offer_id')->where('is_gift', false) as $i) {
            $n += Offer::whereKey($i->offer_id)->where('type', Offer::FLASH)->update(['sold_qty' => \Illuminate\Support\Facades\DB::raw('greatest(0, sold_qty - '.(float) $i->qty.')')]);
        }
        foreach ($totals ? ($order->offers ?? []) : [] as $a) {
            if (! empty($a['id'])) {
                $n += Offer::whereKey($a['id'])->update(['orders_count' => \Illuminate\Support\Facades\DB::raw('case when orders_count > 0 then orders_count - 1 else 0 end'),
                    'discount_given' => \Illuminate\Support\Facades\DB::raw('greatest(0, discount_given - '.(float) ($a['saving'] ?? 0).')')]);
            }
        }
        if ($n) {
            $this->flush();
        }
    }
}
