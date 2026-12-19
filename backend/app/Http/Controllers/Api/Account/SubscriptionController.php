<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Subscription;
use App\Services\Subscription\Subscriptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** কাস্টমারের নিজের সাবস্ক্রিপশন (মডিউল preorder, v1.25.0) */
class SubscriptionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (! Subscriptions::on()) {
            return response()->json(['enabled' => false, 'data' => []]);
        }
        $list = Subscription::where('user_id', $request->user()->id)->where('status', '!=', Subscription::CANCELLED)
            ->with('fromOrder:id,order_no')->latest('id')->get();

        return response()->json(['enabled' => true, 'data' => $list->map(fn (Subscription $s) => self::present($s))->values()]);
    }

    /** অর্ডারের পাতা থেকে: "এটা নিয়মিত পাঠান" */
    public function store(Request $request, string $orderNo, Subscriptions $subs): JsonResponse
    {
        $data = $request->validate(['every' => ['required', Rule::in(array_keys(Subscription::EVERY))]]);
        $order = Order::where('user_id', $request->user()->id)->where('order_no', $orderNo)->firstOrFail();
        abort_unless(Subscriptions::on(), 403);
        try {
            $s = $subs->fromOrder($order, $data['every'], null);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['every' => $e->getMessage()]);
        }

        return response()->json(['data' => self::present($s->load('fromOrder:id,order_no'))], 201);
    }

    /** pause / resume / skip / cancel / every */
    public function update(Request $request, int $id, Subscriptions $subs): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['pause', 'resume', 'skip', 'cancel', 'every'])],
            'every' => ['required_if:action,every', 'nullable', Rule::in(array_keys(Subscription::EVERY))],
        ]);
        abort_unless(Subscriptions::on(), 403);
        $s = Subscription::where('user_id', $request->user()->id)->findOrFail($id);
        try {
            match ($data['action']) {
                'pause' => $subs->pause($s),
                'resume' => $subs->resume($s),
                'skip' => $subs->skip($s),
                'cancel' => $subs->cancel($s),
                'every' => $subs->setEvery($s, (string) $data['every']),
            };
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['action' => $e->getMessage()]);
        }

        return response()->json(['data' => self::present($s->fresh()->load('fromOrder:id,order_no'))]);
    }

    public static function present(Subscription $s): array
    {
        return [
            'id' => $s->id, 'every' => $s->every, 'status' => $s->status, 'next_on' => $s->next_on?->toDateString(),
            'items' => Subscriptions::itemsLabel($s), 'orders_count' => $s->orders_count,
            'from_order' => $s->fromOrder?->order_no, 'last_error' => $s->last_error !== null,
        ];
    }

    /** অর্ডারের পাতায় "Subscribe" দেখাবে কিনা */
    public static function canSubscribe(Order $o): bool
    {
        return Subscriptions::on() && ! in_array($o->status, [Order::CANCELLED, Order::RETURNED], true) && $o->source !== Order::SOURCE_POS
            && ! $o->subscription_id && ! Subscription::where('from_order_id', $o->id)->whereIn('status', [Subscription::ACTIVE, Subscription::PAUSED])->exists();
    }
}
