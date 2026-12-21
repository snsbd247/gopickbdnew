<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * অর্ডারের বিকাশ পেমেন্ট:
 *  - full: পুরো টাকা বিকাশে (payment_method = bkash)
 *  - delivery_charge: COD অর্ডারে ডেলিভারি চার্জ অগ্রিম (require_advance / ফ্রড নিয়ম)
 * টাকা "paid" হয় শুধু সার্ভার থেকে execute + পরিমাণ যাচাইয়ের পর — ক্লায়েন্টের কথায় নয়।
 */
class BkashPaymentService
{
    public function __construct(private BkashClient $client, private NotificationService $notifications) {}

    /** অর্ডারে এখনো কোন পেমেন্ট বাকি (না থাকলে null) */
    public function dueFor(Order $order): ?array
    {
        if ($order->payment_status === 'paid' || in_array($order->status, [Order::CANCELLED, Order::RETURNED], true)) {
            return null;
        }
        // পুরো টাকা অনলাইনে: বিকাশ, আর মডিউল more_gateways-এর SSLCommerz/Nagad (OnlinePayments)
        if (in_array($order->payment_method, OnlinePayments::PREPAID, true)) {
            return ['purpose' => 'full', 'amount' => round((float) $order->total - (float) $order->advance_paid, 2)];
        }
        if ($order->requires_advance && (float) $order->advance_paid < (float) $order->delivery_charge && (float) $order->delivery_charge > 0) {
            return ['purpose' => 'delivery_charge', 'amount' => round((float) $order->delivery_charge - (float) $order->advance_paid, 2)];
        }

        return null;
    }

    /** @return string বিকাশের পেমেন্ট পেজের URL */
    public function start(Order $order): string
    {
        $due = $this->dueFor($order) ?? throw new RuntimeException('Nothing to pay for this order.');

        $res = $this->client->create($due['amount'], $order->order_no, $order->phone, route('payments.bkash.callback'));
        if (empty($res['paymentID']) || empty($res['bkashURL'])) {
            throw new RuntimeException('bKash: '.($res['statusMessage'] ?? $res['errorMessage'] ?? 'could not start payment'));
        }

        Payment::create([
            'order_id' => $order->id,
            'method' => 'bkash_pgw',
            'purpose' => $due['purpose'],
            'amount' => $due['amount'],
            'gateway_payment_id' => $res['paymentID'],
            'payer_reference' => $order->phone,
            'status' => Payment::INITIATED,
            'raw' => ['create' => $res],
        ]);

        return $res['bkashURL'];
    }

    /**
     * বিকাশ থেকে ফেরার পর (callback)। execute করে টাকা যাচাই।
     *
     * @return array{order: ?Order, result: 'success'|'failed'|'cancelled'}
     */
    public function handleCallback(string $paymentId, string $status): array
    {
        $payment = Payment::where('gateway_payment_id', $paymentId)->with('order')->first();
        if (! $payment) {
            return ['order' => null, 'result' => 'failed'];
        }
        if ($payment->status === Payment::COMPLETED) {
            return ['order' => $payment->order, 'result' => 'success']; // দুবার ফিরলে
        }

        if ($status !== 'success') {
            // একই সময়ে অন্য callback টাকা নিয়ে থাকলে COMPLETED মুছে না যায়
            Payment::whereKey($payment->id)->where('status', '!=', Payment::COMPLETED)
                ->update(['status' => $status === 'cancel' ? Payment::CANCELLED : Payment::FAILED, 'raw' => json_encode(($payment->raw ?? []) + ['callback' => $status])]);

            return ['order' => $payment->order, 'result' => $status === 'cancel' ? 'cancelled' : 'failed'];
        }

        try {
            $res = $this->client->execute($paymentId);
            // execute-এ সমস্যা হলে query দিয়ে আসল অবস্থা দেখা
            if (($res['transactionStatus'] ?? null) !== 'Completed') {
                $res = $this->client->query($paymentId) + ['_via' => 'query'];
            }
        } catch (Throwable $e) {
            $res = ['transactionStatus' => 'Error', 'error' => $e->getMessage()];
        }

        $ok = ($res['transactionStatus'] ?? null) === 'Completed'
            && abs((float) ($res['amount'] ?? 0) - (float) $payment->amount) < 0.01
            && ! empty($res['trxID']);

        if (! $ok) {
            Payment::whereKey($payment->id)->where('status', '!=', Payment::COMPLETED)
                ->update(['status' => Payment::FAILED, 'raw' => json_encode(($payment->raw ?? []) + ['execute' => $res])]);
            if (Payment::whereKey($payment->id)->value('status') === Payment::COMPLETED) {
                return ['order' => $payment->order, 'result' => 'success'];
            }

            return ['order' => $payment->order, 'result' => 'failed'];
        }

        $fresh = false;
        $order = DB::transaction(function () use ($payment, $res, &$fresh) {
            // দুটো callback একসাথে এলে টাকা একবারই জমা (row lock করে আবার দেখা)
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status === Payment::COMPLETED) {
                return Order::find($payment->order_id);
            }
            $fresh = true;
            $payment->update(['status' => Payment::COMPLETED, 'trx_id' => $res['trxID'], 'raw' => ($payment->raw ?? []) + ['execute' => $res]]);

            /** @var Order $order */
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->first();
            $paid = round((float) $order->advance_paid + (float) $payment->amount, 2);
            $order->advance_paid = min($paid, (float) $order->total);
            $order->cod_amount = max(0, round((float) $order->total - (float) $order->advance_paid, 2));
            $order->payment_status = $order->cod_amount <= 0 ? 'paid' : 'partial';
            $order->save();

            $order->histories()->create([
                'from_status' => $order->status, 'to_status' => $order->status, 'source' => 'customer',
                'note' => sprintf('bKash payment ৳%s received (TrxID %s)', number_format((float) $payment->amount), $res['trxID']),
            ]);

            return $order;
        });

        // পেমেন্টের পরেই কাস্টমারকে অর্ডার কনফার্মেশন (একবারই)
        if ($fresh) {
            $this->notifications->notify($order, 'order_placed');
        }

        return ['order' => $order, 'result' => 'success'];
    }

    public function refund(Payment $payment, string $reason, ?int $byUserId): void
    {
        // দুবার ক্লিক করলে দুবার রিফান্ড যাতে না যায়
        $lock = \Illuminate\Support\Facades\Cache::lock('bkash-refund-'.$payment->id, 120);
        if (! $lock->get()) {
            throw new RuntimeException('A refund for this payment is already running.');
        }
        try {
            $this->doRefund($payment->fresh(), $reason, $byUserId);
        } finally {
            $lock->release();
        }
    }

    private function doRefund(Payment $payment, string $reason, ?int $byUserId): void
    {
        if ($payment->status !== Payment::COMPLETED || ! $payment->trx_id) {
            throw new RuntimeException('Only completed payments can be refunded.');
        }

        $res = $this->client->refund($payment->gateway_payment_id, $payment->trx_id, (float) $payment->amount, $reason);
        if (($res['transactionStatus'] ?? null) !== 'Completed' || empty($res['refundTrxID'])) {
            throw new RuntimeException('bKash refund failed: '.($res['statusMessage'] ?? $res['errorMessage'] ?? 'unknown'));
        }

        DB::transaction(function () use ($payment, $res, $byUserId) {
            $payment->update(['status' => Payment::REFUNDED, 'refund_trx_id' => $res['refundTrxID'], 'refunded_by' => $byUserId, 'raw' => ($payment->raw ?? []) + ['refund' => $res]]);
            $order = $payment->order;
            $order->advance_paid = max(0, (float) $order->advance_paid - (float) $payment->amount);
            $order->cod_amount = max(0, (float) $order->total - (float) $order->advance_paid);
            $order->payment_status = $order->advance_paid > 0 ? 'partial' : 'refunded';
            $order->save();
        });
    }
}
