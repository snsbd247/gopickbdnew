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

    /** $actions=false → শুধু তথ্য (অর্ডার দেখার সময়), On hold/অগ্রিম নয় */
    public function __construct(public int $orderId, public bool $actions = true) {}

    public function handle(FraudCheckService $fraud): void
    {
        if (($order = Order::find($this->orderId)) && $fraud->enabled()) {
            $this->actions ? $fraud->checkOrder($order) : $fraud->attach($order);
        }
    }
}
