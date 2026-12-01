<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\Marketing\ConversionsApi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Facebook CAPI Purchase — ফ্রড চেকের পরে চলে (একই queue, পরে dispatch), তাই risky হলে বাদ দেয়া যায় */
class SendPurchaseEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [60, 300];

    public function __construct(public int $orderId) {}

    public function handle(ConversionsApi $capi): void
    {
        $order = Order::find($this->orderId);
        if (! $order || $order->capi_sent_at || ! $capi->enabled() || ! ConversionsApi::tracksSource($order->source) || $order->isDemo()) {
            return;
        }
        if (in_array($order->status, [Order::CANCELLED, Order::RETURNED], true)) {
            return;
        }
        // কনফার্মের পরে পাঠানো মোডে স্টাফ ফোনে যাচাই করেছে, তাই তখন risky বাদ দেয়া হয় না
        if ($capi->excludeRisky() && $capi->purchaseOn() === ConversionsApi::ON_PLACED && $order->risk_level === 'risky') {
            return;
        }

        $capi->sendPurchase($order);
        $order->forceFill(['capi_sent_at' => now()])->saveQuietly();
    }
}
