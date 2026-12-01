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

        return response()->json(['user' => $u ? self::payload($u) : null]);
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
                'created_at' => $o->created_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function order(Request $request, string $orderNo, OrderTracking $tracking): JsonResponse
    {
        $order = Order::where('user_id', $request->user()->id)->where('order_no', $orderNo)->firstOrFail();

        return response()->json(['data' => $tracking->present($order)]);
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
