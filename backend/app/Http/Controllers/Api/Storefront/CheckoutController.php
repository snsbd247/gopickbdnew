<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Services\Order\CheckoutException;
use App\Services\Order\OrderPlacement;
use App\Services\Order\OrderService;
use App\Services\Order\PriceCalculator;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function config(OrderPlacement $placement): JsonResponse
    {
        return response()->json([
            'zones' => DeliveryZone::active()->get()->map(fn (DeliveryZone $z) => [
                'id' => $z->id,
                'name' => $z->name,
                'area_type' => $z->area_type,
                'charge' => (float) $z->charge,
                'free_above' => $z->free_above !== null ? (float) $z->free_above : null,
            ]),
            // বিকাশ + (মডিউল more_gateways) SSLCommerz / Nagad
            'payment_methods' => $placement->checkoutMethods(),
        ]);
    }

    public function quote(Request $request, PriceCalculator $calc): JsonResponse
    {
        $data = $request->validate($this->itemRules() + [
            'delivery_zone_id' => ['nullable', 'integer'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $q = $calc->quote($data['items'], $data['delivery_zone_id'] ?? null, $data['coupon'] ?? null, Phone::normalize($data['phone'] ?? null), online: true,
            warehouses: \App\Support\Branches::stockWarehouses(\App\Models\Order::SOURCE_WEBSITE),
            wholesale: \App\Services\Wholesale\Wholesale::dealerForUser($request->user('sanctum')) !== null, offers: 'web');

        return response()->json($this->present($q));
    }

    public function store(Request $request, OrderService $orders, OrderPlacement $placement): JsonResponse
    {
        self::trimAdTags($request);
        $data = $request->validate($this->itemRules() + [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
            'address' => ['required', 'string', 'min:8', 'max:500'],
            'delivery_zone_id' => ['required', 'integer'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['required', 'in:'.implode(',', ['cod', ...$placement->onlineMethods()])],
            'website' => ['nullable', 'max:0'], // honeypot
            'use_wallet' => ['nullable', 'boolean'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:100'],
            'fbclid' => ['nullable', 'string', 'max:255'],
            'ref' => ['nullable', 'string', 'max:20'],
            'ref_at' => ['nullable', 'integer'],
            'request_key' => ['nullable', 'string', 'max:64', 'alpha_num'],
        ]);

        try {
            $order = $orders->place($data, Order::SOURCE_WEBSITE, [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'locale' => app()->getLocale(),
                // শুধু সক্রিয় কাস্টমার অ্যাকাউন্ট (একই ব্রাউজারে অ্যাডমিন লগইন থাকলে অর্ডার অ্যাডমিনের নামে নয়)
                'user_id' => ($u = $request->user('sanctum')) && $u->is_active && $u->type === \App\Models\User::TYPE_CUSTOMER ? $u->id : null,
                'bkash_enabled' => $placement->bkashEnabled(),
                'use_wallet' => (bool) ($data['use_wallet'] ?? false),
                'fbp' => $request->cookie('_fbp'),
                'fbc' => $request->cookie('_fbc'),
            ] + array_intersect_key($data, array_flip(['request_key', 'utm_source', 'utm_medium', 'utm_campaign', 'fbclid', 'ref', 'ref_at'])));
        } catch (CheckoutException $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }

        return response()->json([
            'order_no' => $order->order_no,
            'token' => $order->publicToken(),
            'total' => (float) $order->total,
        ] + $placement->afterPlaced($order), 201);
    }

    /** থ্যাংক-ইউ পেজ: অর্ডার নম্বর + সই করা টোকেন লাগবে */
    public function summary(Request $request, string $orderNo): JsonResponse
    {
        $order = Order::where('order_no', $orderNo)->with('items')->first();

        if (! $order || ! hash_equals($order->publicToken(), (string) $request->query('t'))) {
            abort(404);
        }

        return response()->json(['data' => [
            'order_no' => $order->order_no,
            'status' => $order->status,
            'name' => $order->name,
            'phone' => $order->phone,
            'address' => $order->address,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'advance_paid' => (float) $order->advance_paid,
            'cod_amount' => (float) $order->cod_amount,
            'payment_due' => app(\App\Services\Payment\BkashPaymentService::class)->dueFor($order),
            'payment_label' => \App\Services\Payment\OnlinePayments::label($order->payment_method),
            'subtotal' => (float) $order->subtotal,
            'delivery_charge' => (float) $order->delivery_charge,
            'discount' => (float) $order->discount,
            'vat' => (float) $order->vat_amount,
            'wallet_used' => (float) $order->wallet_used,
            'total' => (float) $order->total,
            'items' => $order->items->map(fn ($i) => [
                'product_id' => $i->product_id,
                'name' => $i->product_name,
                'variant' => $i->variant_label,
                'qty' => $i->qty,
                'unit_price' => (float) $i->unit_price,
                'line_total' => (float) $i->line_total,
            ]),
            'created_at' => $order->created_at?->toIso8601String(),
        ]]);
    }

    /** বিজ্ঞাপনের লম্বা নাম (Facebook-এর campaign name) কেটে রাখা হয় — এর জন্য অর্ডার যেন কখনো না আটকায় */
    public static function trimAdTags(Request $request): void
    {
        foreach (['utm_source' => 100, 'utm_medium' => 100, 'utm_campaign' => 100, 'fbclid' => 255, 'ref' => 20] as $k => $max) {
            $v = $request->input($k);
            if ($v !== null) {
                $request->merge([$k => is_scalar($v) ? mb_substr((string) $v, 0, $max) : null]);
            }
        }
    }

    private function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            // ওজনের পণ্যে দশমিক (1.25 kg); পিসের পণ্যে দশমিক হলে PriceCalculator নিচে কেটে নেয়
            'items.*.qty' => ['required', 'numeric', 'min:0.001', 'max:'.PriceCalculator::MAX_QTY_PER_LINE],
        ];
    }

    private function present(array $q): array
    {
        return [
            'lines' => $q['lines'],
            'subtotal' => $q['subtotal'],
            'delivery_charge' => $q['delivery_charge'],
            'discount' => $q['discount'],
            'offer_discount' => $q['offer_discount'] ?? 0,
            'offers' => $q['offers'] ?? [],
            'vat' => $q['vat'],
            'vat_inclusive' => $q['vat_inclusive'],
            'total' => $q['total'],
            'coupon' => $q['coupon'] ? ['code' => $q['coupon']->code] : null,
            'coupon_message' => $q['coupon_message'],
            'require_advance' => $q['require_advance'],
            'min_order' => $q['min_order'],
            'min_order_short' => $q['min_order_short'],
            'free_delivery_over' => $q['free_delivery_over'],
            'free_delivery_short' => $q['free_delivery_short'],
            'errors' => (object) $q['errors'],
        ];
    }
}
