<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\Fraud\FraudCheckService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** নতুন অর্ডারে ফ্রড চেক (কিউতে — কাস্টমারের অর্ডার স্লো হয় না) */
class RunFraudCheck implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $orderId) {}

    public function handle(FraudCheckService $fraud): void
    {
        if (($order = Order::find($this->orderId)) && $fraud->enabled()) {
            $fraud->checkOrder($order);
        }
    }
}
