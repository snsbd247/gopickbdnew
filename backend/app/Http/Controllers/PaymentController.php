<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\Payment\BkashPaymentService;
use App\Services\Payment\OnlinePayments;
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

    /**
     * SSLCommerz থেকে ফেরা (success/fail/cancel — SSLCommerz ব্রাউজার দিয়ে POST করে, CSRF-মুক্ত)।
     * success হলেও Validation API দিয়ে যাচাইয়ের পরেই টাকা জমা।
     */
    public function sslcommerzReturn(Request $request, string $result, OnlinePayments $online): RedirectResponse
    {
        $r = $online->handleReturn('sslcommerz', (string) $request->input('tran_id'), $result, $request->only(['val_id', 'tran_id', 'amount', 'status']));

        return redirect()->to(self::thankYouUrl($r['order'], $r['result']));
    }

    /** SSLCommerz IPN (সার্ভার-টু-সার্ভার): কাস্টমার ব্রাউজার বন্ধ করে দিলেও টাকা জমা হয় */
    public function sslcommerzIpn(Request $request, OnlinePayments $online): JsonResponse
    {
        $status = strtoupper((string) $request->input('status'));
        $result = in_array($status, ['VALID', 'VALIDATED'], true) ? 'success' : ($status === 'CANCELLED' ? 'cancel' : 'fail');
        $r = $online->handleReturn('sslcommerz', (string) $request->input('tran_id'), $result, $request->only(['val_id', 'tran_id', 'amount', 'status']));

        return response()->json(['result' => $r['result']]);
    }

    /** Nagad থেকে ফেরা: ?payment_ref_id=…&status=Success|Aborted|…&order_id=… → verify API দিয়ে যাচাই */
    public function nagadCallback(Request $request, OnlinePayments $online): RedirectResponse
    {
        $status = strtolower((string) $request->query('status'));
        $result = $status === 'success' ? 'success' : ($status === 'aborted' || $status === 'cancelled' ? 'cancel' : 'fail');
        $r = $online->handleReturn('nagad', (string) $request->query('order_id'), $result, $request->only(['payment_ref_id', 'order_id', 'status']));

        return redirect()->to(self::thankYouUrl($r['order'], $r['result']));
    }

    /** থ্যাংক-ইউ পেজ থেকে "আবার পেমেন্ট করুন" (বিকাশ / SSLCommerz / Nagad — অর্ডারের পেমেন্ট অনুযায়ী) */
    public function retry(Request $request, string $orderNo, OnlinePayments $online): JsonResponse
    {
        $order = Order::where('order_no', $orderNo)->first();
        abort_unless($order && hash_equals($order->publicToken(), (string) $request->query('t')), 404);
        abort_unless($online->dueFor($order) !== null, 422, 'Nothing to pay.');

        try {
            return response()->json(['payment_url' => $online->start($order)]);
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
