<?php

namespace App\Services\Order;

use App\Models\BlockedEntry;
use App\Models\Customer;
use App\Models\IncompleteOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Phone;

/**
 * সব সোর্সের অর্ডার এখান দিয়েই তৈরি হয় (website, landing_page, whatsapp, facebook, phone)।
 * স্টক অর্ডার নেয়ার সময়ই কমে (oversell ঠেকাতে); ক্যানসেল/রিটার্নে ফেরত যায় (OrderStatusService)।
 */
class OrderService
{
    /** একই নম্বর থেকে এত ঘণ্টার মধ্যে আরেকটা অর্ডার = সন্দেহজনক ডুপ্লিকেট */
    public const DUPLICATE_WINDOW_HOURS = 6;

    public function __construct(
        private PriceCalculator $calculator,
        private OrderNumberGenerator $numbers,
    ) {}

    /**
     * @param  array{name:string, phone:string, email?:?string, address:string, delivery_zone_id:int,
     *               items:array, coupon?:?string, note?:?string, payment_method?:string}  $data
     * @param  array{ip?:?string, user_agent?:?string, locale?:string, user_id?:?int, created_by?:?int,
     *               landing_page_id?:?int, utm_source?:?string, utm_medium?:?string, utm_campaign?:?string, fbclid?:?string}  $meta
     */
    public function place(array $data, string $source, array $meta = []): Order
    {
        $phone = Phone::normalize($data['phone']);
        if (! $phone) {
            throw new CheckoutException('phone', __('checkout.invalid_phone'));
        }

        if (BlockedEntry::isBlocked($phone, $meta['ip'] ?? null) || Customer::where('phone', $phone)->where('is_blocked', true)->exists()) {
            throw new CheckoutException('phone', __('checkout.blocked'));
        }

        // শাখা আর গুদাম (Multi-branch): অনলাইন → Head office-এর Online গুদাম; অ্যাডমিনের অর্ডার → স্টাফের শাখা
        $online = in_array($source, \App\Support\Branches::ONLINE_SOURCES, true);
        $branchId = $online ? \App\Support\Branches::headOfficeId() : (int) ($meta['branch_id'] ?? \App\Support\Branches::currentId());
        $warehouseId = \App\Support\Branches::enabled()
            ? ($online ? \App\Support\Branches::onlineWarehouse()->id : app(\App\Services\Inventory\StockService::class)->branchWarehouse($branchId)->id)
            : null;

        return OrderNumberGenerator::retryOnDuplicate(function () use ($data, $source, $meta, $phone, $branchId, $warehouseId) {
            // একই চেকআউট আবার এলে (উত্তর হারিয়ে গেলে ক্রেতা আবার চাপেন): আগের অর্ডারটাই ফেরত, নতুন নয়
            $key = $meta['request_key'] ?? null;
            if ($key && ($done = Order::withoutGlobalScope('branch')->withTrashed()->where('request_key', $key)->first())) {
                if ($done->phone === $phone && ! $done->trashed() && $done->status !== Order::CANCELLED) {
                    return $done->load('items');
                }
                $key = null; // আগেরটা বাতিল (টাকা না আসায়) বা অন্যের: এটা নতুন অর্ডার
            }
            $quote = $this->calculator->quote(
                $data['items'], $data['delivery_zone_id'] ?? null, $data['coupon'] ?? null, $phone, lock: true,
                overrides: $meta['price_overrides'] ?? [], freeDelivery: (bool) ($meta['free_delivery'] ?? false),
                online: $source === Order::SOURCE_WEBSITE,
                warehouses: \App\Support\Branches::stockWarehouses($source, $branchId),
                wholesale: \App\Services\Wholesale\Wholesale::forOrder($source, $phone, $meta['user_id'] ?? null),
                offers: $source === Order::SOURCE_LANDING || ! empty($meta['price_overrides']) || ! empty($meta['quotation_id']) ? null : 'web', // ল্যান্ডিং পেজে নিজের দাম
                extraDiscount: (float) ($meta['extra_discount'] ?? 0), // Quotation-এর কথা দেয়া ছাড় (শুধু অ্যাডমিনের CreateOrder থেকে)
            );

            if (! $quote['zone']) {
                throw new CheckoutException('delivery_zone_id', __('checkout.choose_zone'));
            }
            if ($quote['errors']) {
                $field = array_key_first($quote['errors']);
                throw new CheckoutException($field, $quote['errors'][$field]);
            }
            if (! $quote['lines']) {
                throw new CheckoutException('items', __('checkout.empty_cart'));
            }

            $customer = Customer::firstOrNew(['phone' => $phone]);
            // নিরাপত্তা: কাস্টমার রেকর্ড (আর তার ওয়ালেট) অ্যাকাউন্টে যুক্ত হয় শুধু যখন অ্যাকাউন্টের OTP-যাচাই করা ফোন = অর্ডারের ফোন।
            // নইলে যে কেউ অন্যের নম্বর দিয়ে অর্ডার করে তার রেকর্ড দখল করতে পারত।
            $buyer = ! empty($meta['user_id']) ? \App\Models\User::find($meta['user_id']) : null;
            $ownsPhone = $buyer && $buyer->phone_verified_at && $buyer->phone === $phone;
            // আগের কাস্টমারের নাম/ইমেইল বদলায় শুধু নম্বরের মালিক (বা দোকানের স্টাফ) — গেস্ট অন্যের নম্বরে অর্ডার দিলে নয়
            $mayEdit = ! $customer->exists || $ownsPhone || ! empty($meta['created_by']);
            $customer->fill([
                'name' => $mayEdit || blank($customer->name) ? $data['name'] : $customer->name,
                'email' => $mayEdit || blank($customer->email) ? ($data['email'] ?? $customer->email) : $customer->email,
                'preferred_locale' => $meta['locale'] ?? $customer->preferred_locale,
                'user_id' => $customer->user_id ?? ($ownsPhone ? $buyer->id : null),
            ])->save();

            $isDuplicate = Order::withoutGlobalScope('branch')->where('phone', $phone)
                ->where('created_at', '>=', now()->subHours(self::DUPLICATE_WINDOW_HOURS))
                ->whereNotIn('status', [Order::CANCELLED])
                ->exists();

            $order = Order::create([
                'order_no' => $this->numbers->next($branchId),
                'request_key' => $key,
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'customer_id' => $customer->id,
                'user_id' => $meta['user_id'] ?? null,
                'source' => $source,
                'landing_page_id' => $meta['landing_page_id'] ?? null,
                'created_by' => $meta['created_by'] ?? null,
                'name' => $data['name'],
                'phone' => $phone,
                'email' => $data['email'] ?? null,
                'address' => $data['address'],
                'delivery_zone_id' => $quote['zone']->id,
                'area_type' => $quote['zone']->area_type,
                'subtotal' => $quote['subtotal'],
                'delivery_charge' => $quote['delivery_charge'],
                'discount' => $quote['discount'],
                'offer_discount' => $quote['offer_discount'] ?? 0,
                'offers' => ($quote['offers'] ?? []) ?: null,
                'vat_amount' => $quote['vat'] ?? 0,
                'total' => $quote['total'],
                'advance_paid' => 0,
                'cod_amount' => $quote['total'],
                'payment_method' => $data['payment_method'] ?? 'cod',
                // ডেলিভারি চার্জ অগ্রিম: শুধু COD-এ আর বিকাশ চালু থাকলে (নইলে কাস্টমার দিতে পারবে না)
                'requires_advance' => ($data['payment_method'] ?? 'cod') === 'cod'
                    && (($meta['require_advance'] ?? false) || $quote['require_advance'])
                    && ($meta['bkash_enabled'] ?? false)
                    && $quote['delivery_charge'] > 0,
                'payment_status' => 'unpaid',
                'status' => Order::PENDING,
                'coupon_id' => $quote['coupon']?->id,
                'coupon_code' => $quote['coupon']?->code,
                'customer_note' => $data['note'] ?? null,
                'is_duplicate_suspect' => $isDuplicate,
                'is_preorder' => (bool) ($quote['preorder'] ?? false),
                'is_wholesale' => (bool) ($quote['wholesale'] ?? false),
                'subscription_id' => $meta['subscription_id'] ?? null,
                'locale' => 'en',
                'ip' => $meta['ip'] ?? null,
                'user_agent' => isset($meta['user_agent']) ? mb_substr($meta['user_agent'], 0, 255) : null,
                'utm_source' => $meta['utm_source'] ?? null,
                'utm_medium' => $meta['utm_medium'] ?? null,
                'utm_campaign' => $meta['utm_campaign'] ?? null,
                'fbclid' => $meta['fbclid'] ?? null,
                'fbp' => isset($meta['fbp']) ? mb_substr((string) $meta['fbp'], 0, 255) : null,
                'fbc' => isset($meta['fbc']) ? mb_substr((string) $meta['fbc'], 0, 255) : null,
            ]);

            foreach ($quote['lines'] as $line) {
                $order->items()->create([
                    'product_id' => $line['product_id'],
                    'product_variant_id' => $line['variant_id'],
                    'offer_id' => $line['offer_id'] ?? null, // flash দাম / ফ্রি গিফট (মডিউল offers)
                    'is_gift' => ! empty($line['gift']),
                    // কোন ভেন্ডরের মাল (ফেজ ১৫) — কমিশন আর ভেন্ডরের আয় এখান থেকে
                    'vendor_id' => \App\Models\Product::withTrashed()->whereKey($line['product_id'])->value('vendor_id'),
                    'product_name' => $line['name'],
                    'variant_label' => $line['variant_label'],
                    'sku' => $line['sku'],
                    'unit_price' => $line['unit_price'],
                    // কেনা দামের স্ন্যাপশট (COGS, ফেজ ১০)
                    'unit_cost' => \App\Services\Accounting\CostResolver::unitCost($line['product_id'], $line['variant_id']),
                    'qty' => $line['qty'],
                    'unit' => $line['unit'] ?? null,
                    'line_total' => $line['line_total'],
                ]);
            }
            // স্টক কমানো — গুদাম অনুযায়ী + লেজার (ফেজ ১১; row আগেই lock করা আছে)
            // Multi-branch: গুদামে মাল না থাকলে (pre-order ছাড়া) অর্ডার বাতিল, ঋণাত্মক স্টক নয়
            app(\App\Services\Inventory\StockService::class)->sellOrder($order->load('items'),
                strict: \App\Support\Branches::enabled() && ! $order->is_preorder);
            // ওয়ালেট থেকে দাম (ফেজ ১৩) — শুধু লগইন করা কাস্টমার
            if (! empty($meta['use_wallet']) && ! empty($meta['user_id']) && \App\Services\Wallet\WalletService::on()) {
                $w = app(\App\Services\Wallet\WalletService::class);
                if ($wc = $w->customerOf(\App\Models\User::find($meta['user_id']))) {
                    $w->payOrder($order, $wc);
                }
            }

            // কুপনের সীমা: একসাথে অনেক অর্ডার এলেও সীমার বেশি নয় (শর্তসহ atomic বাড়ানো; না পারলে পুরো অর্ডার বাতিল)
            if ($c = $quote['coupon']) {
                $done = \App\Models\Coupon::whereKey($c->id)
                    ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
                    ->increment('used_count');
                if (! $done) {
                    throw new CheckoutException('coupon', __('checkout.coupon_used_up'));
                }
            }
            $customer->increment('total_orders');
            // অফার: flash-এর বিক্রি গোনা (সীমা পার হলে অর্ডার বাতিল), অফারের হিসাব
            if (! empty($quote['offers'])) {
                app(\App\Services\Marketing\Offers::class)->record($order, $quote);
            }
            // Affiliate লিংক থেকে এলে কমিশনের সারি (মডিউল affiliate; ভুল হলেও অর্ডার আটকায় না)
            if (! empty($meta['ref']) && \App\Services\Affiliate\Affiliates::on()) {
                rescue(fn () => app(\App\Services\Affiliate\Affiliates::class)->attach($order, (string) $meta['ref'], isset($meta['ref_at']) ? (int) $meta['ref_at'] : null), report: true);
            }

            $order->histories()->create([
                'from_status' => null,
                'to_status' => Order::PENDING,
                'note' => 'Order placed via '.(Order::SOURCES[$source] ?? $source).(! empty($quote['preorder']) ? ' (pre-order)' : ''),
                'changed_by' => $meta['created_by'] ?? null,
                'source' => isset($meta['created_by']) ? 'admin' : 'customer',
            ]);

            IncompleteOrder::markConverted($order);
            \App\Jobs\RunFraudCheck::dispatch($order->id)->afterCommit();
            // অটো কনফার্মেশন কল (মডিউল + দোকান চালু করলে; plan.md §৯.ক)
            \Illuminate\Support\Facades\DB::afterCommit(fn () => rescue(fn () => app(\App\Services\AutoCall\AutoCallService::class)->schedule($order), report: true));
            // অ্যাডমিন প্যানেলের বেলে "নতুন অর্ডার" (পপ-আপ আসে NewOrderAlert থেকে)
            \Illuminate\Support\Facades\DB::afterCommit(fn () => rescue(fn () => \App\Livewire\NewOrderAlert::notifyStaff($order), report: true));
            // Facebook CAPI Purchase — ফ্রড চেকের পরে চলবে (একই queue, পরে dispatch)
            if (\App\Services\Marketing\ConversionsApi::tracksSource($source)
                && app(\App\Services\Marketing\ConversionsApi::class)->purchaseOn() === \App\Services\Marketing\ConversionsApi::ON_PLACED) {
                \App\Jobs\SendPurchaseEvent::dispatch($order->id)->afterCommit();
            }

            return $order->load('items');
        });
    }

    public static function creatorMeta(?User $user): array
    {
        return $user ? ['created_by' => $user->id] : [];
    }
}
