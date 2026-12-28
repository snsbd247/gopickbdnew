<?php

namespace App\Services\Payment\Gateways;

use App\Models\Order;
use App\Models\Payment;

/**
 * বিকাশের বাইরের অনলাইন পেমেন্ট গেটওয়ে (মডিউল more_gateways, v1.34.0)।
 * বিকাশের নিজের কোড (BkashPaymentService) আলাদা থাকে, বদলায় না।
 */
interface PaymentGateway
{
    /** orders.payment_method আর payments.method-এ যে মান বসে */
    public function code(): string;

    public function label(): string;

    /** মডিউল চালু + অ্যাডমিন থেকে চালু + credential দেয়া */
    public function enabled(): bool;

    /** পেমেন্ট শুরু: গেটওয়ের পেমেন্ট পেজের URL ফেরত দেয় (ব্যর্থ হলে RuntimeException) */
    public function start(Payment $payment, Order $order): string;

    /**
     * গেটওয়ে থেকে ফেরার পর সার্ভার থেকে যাচাই — ব্রাউজারের পাঠানো "success" বিশ্বাস করা হয় না।
     *
     * @return array{ok: bool, trx_id: ?string, amount: ?float, raw: array}
     */
    public function verify(Payment $payment, array $input): array;

    /**
     * ক্রেতা ফিরে না এলে বা উত্তর না এলে: শুধু আমাদের লেনদেন নম্বর দিয়ে গেটওয়েকে জিজ্ঞেস (payments:recheck)।
     *
     * @return array{ok: bool, trx_id: ?string, amount: ?float, raw: array}
     */
    public function recheck(Payment $payment): array;
}
