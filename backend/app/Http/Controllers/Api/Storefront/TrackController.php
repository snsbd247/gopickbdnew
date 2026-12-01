<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\OrderTracking;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** অর্ডার ট্র্যাকিং: অর্ডার নম্বর + মোবাইল নম্বর, অথবা মেসেজের সই করা লিংক */
class TrackController extends Controller
{
    public function lookup(Request $request, OrderTracking $tracking): JsonResponse
    {
        $data = $request->validate(['order_no' => ['required', 'string', 'max:20'], 'phone' => ['required', 'string', 'max:20']]);
        $phone = Phone::normalize($data['phone']);
        $order = $phone ? Order::where('order_no', mb_strtoupper(trim($data['order_no'])))->where('phone', $phone)->first() : null;

        if (! $order) {
            throw ValidationException::withMessages(['order_no' => __('track.not_found')]);
        }

        return response()->json(['data' => $tracking->present($order)]);
    }

    public function show(Request $request, string $orderNo, OrderTracking $tracking): JsonResponse
    {
        $order = Order::where('order_no', $orderNo)->first();
        abort_unless($order && hash_equals($order->publicToken(), (string) $request->query('t')), 404);

        return response()->json(['data' => $tracking->present($order)]);
    }
}
