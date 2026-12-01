<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\Notification\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOrderNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [60, 300];

    public function __construct(public int $orderId, public string $event) {}

    public function handle(NotificationService $notifications): void
    {
        if ($order = Order::find($this->orderId)) {
            $notifications->send($order, $this->event);
        }
    }
}
