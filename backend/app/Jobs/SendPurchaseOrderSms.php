<?php

namespace App\Jobs;

use App\Models\DemoRecord;
use App\Models\NotificationLog;
use App\Models\PurchaseOrder;
use App\Services\Sms\SmsManager;
use App\Support\Phone;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Purchase order-এর লিংক সাপ্লায়ারকে SMS-এ (queue — বাইরের API কল) */
class SendPurchaseOrderSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $orderId, public string $message) {}

    public function handle(SmsManager $sms): void
    {
        $po = PurchaseOrder::with('supplier')->find($this->orderId);
        $phone = Phone::normalize((string) $po?->supplier?->phone);
        if (! $phone || DemoRecord::has($po->supplier)) {
            return; // ডেমো সাপ্লায়ারের নম্বরে কখনো SMS নয়
        }
        $r = $sms->deliver($phone, $this->message);
        NotificationLog::create([
            'phone' => $phone, 'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'purchase_order',
            'message' => $this->message, 'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
