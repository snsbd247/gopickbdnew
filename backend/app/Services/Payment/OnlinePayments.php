<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Notification\NotificationService;
use App\Services\Payment\Gateways\NagadGateway;
use App\Services\Payment\Gateways\PaymentGateway;
use App\Services\Payment\Gateways\SslCommerzGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * সব অনলাইন পেমেন্ট এক জায়গায় (v1.34.0): বিকাশ (আগের মতোই BkashPaymentService) + মডিউল more_gateways-এর
 * SSLCommerz আর Nagad। ডেলিভারি চার্জ অগ্রিম আগের মতো শুধু বিকাশে।
 */
class OnlinePayments
{
    /** যে payment_method-এ পুরো টাকা আগে দিতে হয় */
    public const PREPAID = ['bkash', 'sslcommerz', 'nagad'];

    /** মডিউল more_gateways-এর গেটওয়ে */
    public const GATEWAYS = ['sslcommerz', 'nagad'];

    public function __construct(
        private BkashClient $bkash,
        private BkashPaymentService $bkashPayments,
        private NotificationService $notifications,
    ) {}

    public function gateway(string $code): PaymentGateway
    {
        return match ($code) {
            'sslcommerz' => app(SslCommerzGateway::class),
            'nagad' => app(NagadGateway::class),
            default => throw new InvalidArgumentException("Unknown payment gateway [$code]"),
        };
    }

    /** চেকআউটে COD ছাড়া যে পেমেন্টগুলো চালু (ক্রমসহ) */
    public function methods(): array
    {
        $on = $this->bkash->enabled() ? ['bkash'] : [];
        foreach (self::GATEWAYS as $g) {
            if ($this->gateway($g)->enabled()) {
                $on[] = $g;
            }
        }

        return $on;
    }

    /** চেকআউট/ল্যান্ডিং-এর তালিকা: cod সবসময়; বিকাশ সবসময় দেখায় (বন্ধ = "শিগগিরই"); বাকিগুলো চালু থাকলেই */
    public function checkoutList(): array
    {
        $on = $this->methods();
        $list = [['code' => 'cod', 'enabled' => true], ['code' => 'bkash', 'enabled' => in_array('bkash', $on, true)]];
        foreach (self::GATEWAYS as $g) {
            if (in_array($g, $on, true)) {
                $list[] = ['code' => $g, 'enabled' => true];
            }
        }

        return $list;
    }

    public function dueFor(Order $order): ?array
    {
        return $this->bkashPayments->dueFor($order);
    }

    /** @return string পেমেন্ট পেজের URL */
    public function start(Order $order): string
    {
        $due = $this->dueFor($order) ?? throw new RuntimeException('Nothing to pay for this order.');
        if ($due['purpose'] !== 'full' || ! in_array($order->payment_method, self::GATEWAYS, true)) {
            return $this->bkashPayments->start($order);
        }

        $gateway = $this->gateway($order->payment_method);
        if (! $gateway->enabled()) {
            throw new RuntimeException($gateway->label().' is turned off.');
        }

        $payment = Payment::create([
            'order_id' => $order->id,
            'method' => $gateway->code(),
            'purpose' => $due['purpose'],
            'amount' => $due['amount'],
            // গেটওয়ের কাছে আমাদের লেনদেন নম্বর: ইংরেজি অক্ষর/সংখ্যা, ২০ অক্ষরের মধ্যে, প্রতিবার নতুন
            'gateway_payment_id' => 'P'.$order->id.'X'.Str::upper(Str::random(8)),
            'payer_reference' => $order->phone,
            'status' => Payment::INITIATED,
            'raw' => [],
        ]);

        try {
            return $gateway->start($payment, $order);
        } catch (Throwable $e) {
            Payment::whereKey($payment->id)->where('status', Payment::INITIATED)->update(['status' => Payment::FAILED]);
            throw $e;
        }
    }

    /**
     * গেটওয়ে থেকে ফেরা (ব্রাউজার বা IPN)। সার্ভার থেকে যাচাই করে টাকা জমা।
     *
     * @return array{order: ?Order, result: 'success'|'failed'|'cancelled'}
     */
    public function handleReturn(string $gatewayCode, string $ourId, string $result, array $input): array
    {
        $payment = $ourId !== '' ? Payment::where('method', $gatewayCode)->where('gateway_payment_id', $ourId)->with('order')->first() : null;
        if (! $payment) {
            return ['order' => null, 'result' => 'failed'];
        }
        if ($payment->status === Payment::COMPLETED) {
            return ['order' => $payment->order, 'result' => 'success'];
        }

        if ($result !== 'success') {
            Payment::whereKey($payment->id)->where('status', '!=', Payment::COMPLETED)
                ->update(['status' => $result === 'cancel' ? Payment::CANCELLED : Payment::FAILED, 'raw' => json_encode(($payment->raw ?? []) + ['return' => $result])]);

            return ['order' => $payment->order, 'result' => $result === 'cancel' ? 'cancelled' : 'failed'];
        }

        try {
            $v = $this->gateway($gatewayCode)->verify($payment, $input);
        } catch (Throwable $e) {
            report($e);
            $v = ['ok' => false, 'trx_id' => null, 'amount' => null, 'raw' => ['error' => $e->getMessage()]];
        }

        if (! $v['ok'] || empty($v['trx_id'])) {
            Payment::whereKey($payment->id)->where('status', '!=', Payment::COMPLETED)
                ->update(['status' => Payment::FAILED, 'raw' => json_encode(($payment->raw ?? []) + ['verify' => $v['raw']])]);
            if (Payment::whereKey($payment->id)->value('status') === Payment::COMPLETED) {
                return ['order' => $payment->order, 'result' => 'success'];
            }

            return ['order' => $payment->order, 'result' => 'failed'];
        }

        $label = $this->gateway($gatewayCode)->label();
        $fresh = false;
        $order = DB::transaction(function () use ($payment, $v, $label, &$fresh) {
            // ব্রাউজার আর IPN একসাথে এলে টাকা একবারই জমা
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status === Payment::COMPLETED) {
                return Order::find($payment->order_id);
            }
            $fresh = true;
            $payment->update(['status' => Payment::COMPLETED, 'trx_id' => mb_substr((string) $v['trx_id'], 0, 191), 'raw' => ($payment->raw ?? []) + ['verify' => $v['raw']]]);

            /** @var Order $order */
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->first();
            $paid = round((float) $order->advance_paid + (float) $payment->amount, 2);
            $order->advance_paid = min($paid, (float) $order->total);
            $order->cod_amount = max(0, round((float) $order->total - (float) $order->advance_paid, 2));
            $order->payment_status = $order->cod_amount <= 0 ? 'paid' : 'partial';
            $order->save();

            $order->histories()->create([
                'from_status' => $order->status, 'to_status' => $order->status, 'source' => 'customer',
                'note' => sprintf('%s payment ৳%s received (TrxID %s)', $label, number_format((float) $payment->amount), $payment->trx_id),
            ]);

            return $order;
        });

        if ($fresh) {
            $this->notifications->notify($order, 'order_placed');
        }

        return ['order' => $order, 'result' => 'success'];
    }

    /**
     * SSLCommerz/Nagad-এর রিফান্ড গেটওয়ের মার্চেন্ট প্যানেল থেকে দেয়া হয় — এখানে শুধু হিসাবে লেখা
     * (অর্ডারের পরিশোধ কমে, হিসাবের এন্ট্রি উল্টায়)।
     */
    public function markRefunded(Payment $payment, string $reference, ?int $byUserId): void
    {
        DB::transaction(function () use ($payment, $reference, $byUserId) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status !== Payment::COMPLETED) {
                throw new RuntimeException('Only completed payments can be refunded.');
            }
            if ($payment->method === 'bkash_pgw') {
                throw new RuntimeException('bKash payments are refunded through bKash.');
            }
            $payment->update(['status' => Payment::REFUNDED, 'refund_trx_id' => mb_substr($reference, 0, 191), 'refunded_by' => $byUserId]);
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->first();
            $order->advance_paid = max(0, (float) $order->advance_paid - (float) $payment->amount);
            $order->cod_amount = max(0, (float) $order->total - (float) $order->advance_paid);
            $order->payment_status = $order->advance_paid > 0 ? 'partial' : 'refunded';
            $order->save();
        });
    }

    /** payments.method → লেখা */
    public static function label(?string $method): string
    {
        return match ($method) {
            'bkash_pgw', 'bkash' => 'bKash',
            'sslcommerz' => 'SSLCommerz',
            'nagad' => 'Nagad',
            default => (string) $method,
        };
    }
}
