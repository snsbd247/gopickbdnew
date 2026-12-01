<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\Order;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** অর্ডার পেজ থেকে স্টাফের লেখা SMS (queue-তে — বাইরের API কল) */
class SendCustomSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $orderId, public string $message) {}

    public function handle(SmsManager $sms): void
    {
        $order = Order::find($this->orderId);
        if (! $order || $order->isDemo()) {
            return; // ডেমো অর্ডারের নম্বরে কখনো SMS নয়
        }
        $r = $sms->deliver($order->phone, $this->message);
        NotificationLog::create([
            'order_id' => $order->id, 'customer_id' => $order->customer_id, 'phone' => $order->phone,
            'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'custom', 'message' => $this->message,
            'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
