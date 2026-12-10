<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\CustomerCancellation;
use App\Services\Order\OrderTracking;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * অর্ডার ট্র্যাকিং:
 * - এক বক্স (`q` = অর্ডার নম্বর বা মোবাইল) → সীমিত তথ্য (নাম/ফোন/ঠিকানা নয়), মোবাইলে শেষ ১০টা অর্ডার
 * - অর্ডার নম্বর + মোবাইল → পুরো তথ্য; মেসেজের সই করা লিংক → পুরো তথ্য
 * - কাস্টমারের নিজে বাতিল: অর্ডার নম্বর + মোবাইল মিলতে হবে, তারপর অর্ডারের নম্বরে যাওয়া OTP
 */
class TrackController extends Controller
{
    public const PHONE_LIMIT = 10;

    public function lookup(Request $request, OrderTracking $tracking): JsonResponse
    {
        if ($request->filled('q')) {
            return $this->search($request, $tracking);
        }

        $data = $request->validate(['order_no' => ['required', 'string', 'max:20'], 'phone' => ['required', 'string', 'max:20']]);
        $order = $this->match($data['order_no'], $data['phone']);
        if (! $order) {
            throw ValidationException::withMessages(['order_no' => __('track.not_found')]);
        }

        return response()->json(['data' => $tracking->present($order)]);
    }

    private function search(Request $request, OrderTracking $tracking): JsonResponse
    {
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'max:30']])['q']);

        $orders = Order::where('order_no', mb_strtoupper($q))->limit(1)->get();
        if ($orders->isEmpty() && ($phone = Phone::normalize($q))) {
            $orders = Order::where('phone', $phone)->latest('id')->limit(self::PHONE_LIMIT)->get();
        }
        if ($orders->isEmpty()) {
            throw ValidationException::withMessages(['q' => __('track.not_found_any')]);
        }

        return response()->json(['data' => $orders->map(fn (Order $o) => $tracking->presentPublic($o))->values()]);
    }

    public function show(Request $request, string $orderNo, OrderTracking $tracking): JsonResponse
    {
        $order = Order::where('order_no', $orderNo)->first();
        abort_unless($order && hash_equals($order->publicToken(), (string) $request->query('t')), 404);

        return response()->json(['data' => $tracking->present($order)]);
    }

    /** গেস্ট বাতিলের ধাপ ১: অর্ডার নম্বর + মোবাইল মিললে অর্ডারের নম্বরে OTP */
    public function cancelOtp(Request $request, string $orderNo, CustomerCancellation $svc): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $order = $this->match($orderNo, $data['phone']);
        if (! $order) {
            throw ValidationException::withMessages(['phone' => __('cancel.not_found')]);
        }

        return self::otpResponse($svc->sendOtp($order, $request->ip()));
    }

    /** @param array{code: string, phone_hint: string} $r */
    public static function otpResponse(array $r): JsonResponse
    {
        return response()->json(array_filter([
            'sent' => true,
            'phone_hint' => $r['phone_hint'],
            // শুধু লোকাল ডেভেলপমেন্টে (আসল SMS নেই) — প্রোডাকশনে কখনো না
            'debug_code' => app()->isLocal() && config('app.debug') ? $r['code'] : null,
        ], fn ($v) => $v !== null));
    }

    /** গেস্ট বাতিলের ধাপ ২: অর্ডার নম্বর + মোবাইল + অর্ডারের নম্বরে যাওয়া OTP মিললে */
    public function cancel(Request $request, string $orderNo, CustomerCancellation $svc, OrderTracking $tracking): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']] + CustomerCancellation::rules());
        $order = $this->match($orderNo, $data['phone']);
        if (! $order) {
            throw ValidationException::withMessages(['phone' => __('cancel.not_found')]);
        }

        $svc->cancel($order, $data['reason'], $data['note'] ?? null, 'guest', $request->user(), $request->ip(), $data['otp']);

        return response()->json(['message' => __('cancel.done'), 'data' => $tracking->presentPublic($order->refresh())]);
    }

    private function match(string $orderNo, string $phone): ?Order
    {
        $phone = Phone::normalize($phone);

        return $phone ? Order::where('order_no', mb_strtoupper(trim($orderNo)))->where('phone', $phone)->first() : null;
    }
}
