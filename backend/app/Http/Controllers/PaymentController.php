<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Payment\BkashPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class PaymentController extends Controller
{
    /** বিকাশ পেমেন্ট শেষে ব্রাউজার এখানে ফেরে → যাচাই → থ্যাংক-ইউ পেজে পাঠানো */
    public function bkashCallback(Request $request, BkashPaymentService $bkash): RedirectResponse
    {
        $paymentId = (string) $request->query('paymentID');
        $status = (string) $request->query('status');

        $r = $paymentId ? $bkash->handleCallback($paymentId, $status) : ['order' => null, 'result' => 'failed'];

        return redirect()->to(self::thankYouUrl($r['order'], $r['result']));
    }

    /** থ্যাংক-ইউ পেজ থেকে "আবার পেমেন্ট করুন" */
    public function retry(Request $request, string $orderNo, BkashPaymentService $bkash): JsonResponse
    {
        $order = Order::where('order_no', $orderNo)->first();
        abort_unless($order && hash_equals($order->publicToken(), (string) $request->query('t')), 404);
        abort_unless($bkash->dueFor($order) !== null, 422, 'Nothing to pay.');

        try {
            return response()->json(['payment_url' => $bkash->start($order)]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => __('payment.start_failed')], 503);
        }
    }

    public static function thankYouUrl(?Order $order, string $result): string
    {
        if (! $order) {
            return url('/?payment=failed');
        }
        $q = 'payment='.$result.'&t='.$order->publicToken();

        if ($order->source === Order::SOURCE_LANDING && $order->landingPage) {
            return url('/lp/'.$order->landingPage->slug.'/thank-you?o='.$order->order_no.'&'.$q);
        }

        return url(($order->locale === 'bn' ? '/bn' : '').'/order/'.$order->order_no.'/thank-you?'.$q);
    }
}
