<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\OrderFeedback;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** ফিডব্যাকের লিংক SMS-এ (queue — বাইরের API কল) */
class SendFeedbackSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $feedbackId, public string $message) {}

    public function handle(SmsManager $sms): void
    {
        $f = OrderFeedback::with('order')->find($this->feedbackId);
        if (! $f || ! $f->order || $f->order->isDemo()) {
            return; // ডেমো অর্ডারের নম্বরে কখনো SMS নয়
        }
        $r = $sms->deliver($f->phone, $this->message);
        NotificationLog::create([
            'order_id' => $f->order_id, 'customer_id' => $f->customer_id, 'phone' => $f->phone, 'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'feedback',
            'message' => $this->message, 'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
