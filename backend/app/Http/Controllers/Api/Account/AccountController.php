<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\ProductCardResource;
use App\Models\Address;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Services\Catalog\ProductQuery;
use App\Services\Order\OrderTracking;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** লগইন করা কাস্টমারের অ্যাকাউন্ট (auth:sanctum) */
class AccountController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        $u = $request->user('sanctum');
        // অ্যাডমিন/ভেন্ডর বা বন্ধ অ্যাকাউন্ট স্টোরফ্রন্টে "লগইন" নয়
        $ok = $u && $u->is_active && $u->type === \App\Models\User::TYPE_CUSTOMER;

        return response()->json(['user' => $ok ? self::payload($u) : null]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => self::payload($request->user())]);
    }

    private static function payload(\App\Models\User $u): array
    {
        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone,
            'phone_verified' => $u->phone_verified_at !== null,
        ];
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $u = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:191', Rule::unique('users', 'email')->ignore($u->id)],
        ]);
        $u->update($data);

        return $this->me($request);
    }

    public function orders(Request $request): JsonResponse
    {
        $page = Order::where('user_id', $request->user()->id)->withCount('items')->latest()->paginate(10);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Order $o) => [
                'order_no' => $o->order_no,
                'status' => $o->status,
                'total' => (float) $o->total,
                'items_count' => $o->items_count,
                'can_cancel' => \App\Services\Order\CustomerCancellation::allowed($o),
                'created_at' => $o->created_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function order(Request $request, string $orderNo, OrderTracking $tracking): JsonResponse
    {
        $order = Order::where('user_id', $request->user()->id)->where('order_no', $orderNo)->with('items')->firstOrFail();

        return response()->json(['data' => $tracking->present($order) + $this->returnInfo($order)
            + ['can_subscribe' => \App\Http\Controllers\Api\Account\SubscriptionController::canSubscribe($order),
                // পেমেন্ট মাঝপথে থেমে গেলে এখান থেকেও "Pay now"
                'payment' => [
                    'payment_due' => app(\App\Services\Payment\OnlinePayments::class)->dueFor($order),
                    'advance_paid' => (float) $order->advance_paid, 'cod_amount' => (float) $order->cod_amount,
                    'payment_label' => \App\Services\Payment\OnlinePayments::label($order->payment_method), 'token' => $order->publicToken(),
                ]]]);
    }

    /** আগের অর্ডারের পণ্য কার্টে আবার (এখনকার দাম; বন্ধ/স্টক-শেষ পণ্য বাদ, নাম ফেরত) — v1.18.0 */
    public function reorder(Request $request, string $orderNo, \App\Services\Order\Reorder $reorder): JsonResponse
    {
        $order = Order::where('user_id', $request->user()->id)->where('order_no', $orderNo)->firstOrFail();

        return response()->json(['data' => $reorder->cartItems($order)]);
    }

    /** নিজের অর্ডার বাতিল (কনফার্মের আগে, কারণসহ) */
    /** বাতিলের ধাপ ১: অর্ডারের মোবাইল নম্বরে OTP (অ্যাকাউন্টে লগইন থাকলেও) */
    public function cancelOrderOtp(Request $request, string $orderNo, \App\Services\Order\CustomerCancellation $svc): JsonResponse
    {
        $order = Order::where('user_id', $request->user()->id)->where('order_no', $orderNo)->firstOrFail();

        return \App\Http\Controllers\Api\Storefront\TrackController::otpResponse($svc->sendOtp($order, $request->ip()));
    }

    public function cancelOrder(Request $request, string $orderNo, \App\Services\Order\CustomerCancellation $svc, OrderTracking $tracking): JsonResponse
    {
        $data = $request->validate(\App\Services\Order\CustomerCancellation::rules());
        $order = Order::where('user_id', $request->user()->id)->where('order_no', $orderNo)->firstOrFail();
        $svc->cancel($order, $data['reason'], $data['note'] ?? null, 'account', $request->user(), $request->ip(), $data['otp']);

        return response()->json(['message' => __('cancel.done'), 'data' => $tracking->present($order->refresh()) + $this->returnInfo($order)]);
    }

    /** ওয়ালেট (ফেজ ১৩): ব্যালেন্স + শেষ ৫০টা লেনদেন + লয়্যালটি পয়েন্ট */
    public function wallet(Request $request): JsonResponse
    {
        $svc = app(\App\Services\Wallet\WalletService::class);
        $c = $svc->customerOf($request->user());
        if (! \App\Services\Wallet\WalletService::on() || ! $c) {
            return response()->json(['data' => ['enabled' => \App\Services\Wallet\WalletService::on(), 'balance' => 0, 'points' => 0, 'gift_cards' => false, 'transactions' => []]]);
        }

        return response()->json(['data' => $this->walletPayload($svc, $c)]);
    }

    /** লয়্যালটি পয়েন্ট → ওয়ালেটের টাকা (কাস্টমার নিজে) */
    public function convertPoints(Request $request): JsonResponse
    {
        $data = $request->validate(['points' => ['required', 'integer', 'min:1', 'max:10000000']]);
        $svc = app(\App\Services\Wallet\WalletService::class);
        $c = $svc->customerOf($request->user());
        if (! $c) {
            abort(403);
        }
        try {
            $svc->convertPoints($c, (int) $data['points']);
        } catch (\RuntimeException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['points' => $e->getMessage()]);
        }

        return response()->json(['data' => $this->walletPayload($svc, $c->fresh())]);
    }

    /** গিফট কার্ড / ভাউচারের কোড → পুরো টাকা নিজের Wallet-এ (মডিউল gift_cards) */
    public function redeemGiftCard(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);
        $svc = app(\App\Services\Wallet\WalletService::class);
        $c = $svc->customerOf($request->user());
        if (! $c || ! \App\Services\GiftCard\GiftCards::on()) {
            abort(403);
        }
        try {
            $added = app(\App\Services\GiftCard\GiftCards::class)->redeem((string) $data['code'], $c);
        } catch (\RuntimeException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['code' => $e->getMessage()]);
        }

        return response()->json(['data' => $this->walletPayload($svc, $c->fresh()), 'added' => $added]);
    }

    private function walletPayload(\App\Services\Wallet\WalletService $svc, \App\Models\Customer $c): array
    {
        $w = $svc->walletFor($c);

        return [
            'enabled' => true, 'balance' => (float) $w->balance, 'cashback_percent' => \App\Services\Wallet\WalletService::cashbackPercent(),
            'points' => (int) $c->loyalty_points, 'points_rate' => \App\Services\Wallet\WalletService::pointsRate(),
            'points_min' => \App\Services\Wallet\WalletService::pointsMin(),
            'gift_cards' => \App\Services\GiftCard\GiftCards::on(),
            'transactions' => $w->transactions()->latest('id')->limit(50)->get()->map(fn ($t) => [
                'amount' => (float) $t->amount, 'balance_after' => (float) $t->balance_after, 'type' => $t->type, 'note' => $t->note,
                'created_at' => $t->created_at?->toIso8601String(),
            ]),
        ];
    }

    /** রিটার্নের তথ্য (ফেজ ১২): কী ফেরত দেয়া যায় আর আগের অনুরোধগুলো */
    private function returnInfo(Order $order): array
    {
        if (! \App\Support\Modules::enabled('returns')) {
            return ['returns' => [], 'can_return' => false, 'returnable' => []];
        }
        $svc = app(\App\Services\Returns\ReturnService::class);
        $left = $svc->returnable($order);

        return [
            'can_return' => $svc->customerCanRequest($order),
            'return_window_days' => \App\Services\Returns\ReturnService::windowDays(),
            'returnable' => $order->items->filter(fn ($i) => isset($left[$i->id]))->map(fn ($i) => [
                'order_item_id' => $i->id, 'name' => $i->product_name, 'variant' => $i->variant_label, 'max_qty' => $left[$i->id],
            ])->values(),
            'return_reasons' => collect(\App\Models\ReturnRequest::REASONS)->except(['refused', 'not_reachable'])->keys()->values(),
            'returns' => \App\Models\ReturnRequest::where('order_id', $order->id)->with('items')->latest('id')->get()->map(fn ($r) => [
                'return_no' => $r->return_no, 'status' => $r->status, 'reason' => $r->reason, 'created_at' => $r->created_at?->toIso8601String(),
                'refund_method' => $r->refund_method, 'refund_amount' => (float) $r->refund_amount,
                'items' => $r->items->map(fn ($i) => ['name' => $i->product_name, 'qty' => $i->qty])->all(),
            ]),
        ];
    }

    /** কাস্টমারের রিটার্নের অনুরোধ (ফেজ ১২): পণ্য, পরিমাণ, কারণ, ছবি (৩টা পর্যন্ত) */
    public function requestReturn(Request $request, string $orderNo): JsonResponse
    {
        $order = Order::where('user_id', $request->user()->id)->where('order_no', $orderNo)->with('items')->firstOrFail();
        $svc = app(\App\Services\Returns\ReturnService::class);
        abort_unless($svc->customerCanRequest($order), 422, __('account.return_not_allowed'));

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'min:0', 'max:999'],
            'reason' => ['required', 'string', Rule::in(array_keys(\App\Models\ReturnRequest::REASONS))],
            'note' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:3'],
            'photos.*' => ['image', 'max:4096'],
        ]);
        $photos = collect($request->file('photos', []))->map(fn ($f) => $f->store('returns', 'public'))->all();

        try {
            $r = $svc->create($order, $data['items'], $data['reason'], $data['note'] ?? null, $photos, 'customer', 'customer');
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        }

        return response()->json(['data' => ['return_no' => $r->return_no, 'status' => $r->status]], 201);
    }

    // ---- ঠিকানা ----

    public function addresses(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->addresses()->get()]);
    }

    public function saveAddress(Request $request, ?Address $address = null): JsonResponse
    {
        $u = $request->user();
        abort_if($address && $address->user_id !== $u->id, 404);

        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'min:8', 'max:500'],
            'delivery_zone_id' => ['nullable', 'integer', Rule::exists(DeliveryZone::class, 'id')],
            'is_default' => ['boolean'],
        ]);
        $data['phone'] = Phone::normalize($data['phone']) ?? throw ValidationException::withMessages(['phone' => __('checkout.invalid_phone')]);

        if (! $address && $u->addresses()->count() >= 10) {
            throw ValidationException::withMessages(['address' => 'Maximum 10 addresses.']);
        }

        $address = $address ? tap($address)->update($data) : $u->addresses()->create($data);
        if ($address->is_default || $u->addresses()->count() === 1) {
            $u->addresses()->whereKeyNot($address->id)->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        }

        return response()->json(['data' => $address->fresh()], $request->isMethod('post') ? 201 : 200);
    }

    public function deleteAddress(Request $request, Address $address): JsonResponse
    {
        abort_if($address->user_id !== $request->user()->id, 404);
        $address->delete();

        return response()->json(['ok' => true]);
    }

    // ---- উইশলিস্ট ----

    public function wishlist(Request $request): JsonResponse
    {
        $ids = $request->user()->wishlistProducts()->pluck('products.id');
        $products = ProductQuery::base()->whereIn('products.id', $ids)->get();

        return response()->json(['ids' => $ids, 'data' => ProductCardResource::collection($products)]);
    }

    /** লোকাল (গেস্ট) উইশলিস্ট লগইনের পর সার্ভারে মিলিয়ে দেয়া */
    public function syncWishlist(Request $request): JsonResponse
    {
        $data = $request->validate(['add' => ['array', 'max:100'], 'add.*' => ['integer'], 'remove' => ['array', 'max:100'], 'remove.*' => ['integer']]);
        $u = $request->user();
        $valid = Product::whereIn('id', $data['add'] ?? [])->pluck('id');
        $u->wishlistProducts()->syncWithoutDetaching($valid);
        if (! empty($data['remove'])) {
            $u->wishlistProducts()->detach($data['remove']);
        }

        return response()->json(['ids' => $u->wishlistProducts()->pluck('products.id')]);
    }
}
