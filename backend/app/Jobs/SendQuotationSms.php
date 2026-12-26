<?php

namespace App\Jobs;

use App\Models\DemoRecord;
use App\Models\NotificationLog;
use App\Models\Quotation;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Quotation-এর লিংক কাস্টমারকে SMS-এ (queue — বাইরের API কল) */
class SendQuotationSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $quotationId, public string $message) {}

    public function handle(SmsManager $sms): void
    {
        $q = Quotation::with('customer')->find($this->quotationId);
        if (! $q || ($q->customer && DemoRecord::has($q->customer))) {
            return; // ডেমো কাস্টমারের নম্বরে কখনো SMS নয়
        }
        $r = $sms->deliver($q->phone, $this->message);
        NotificationLog::create([
            'customer_id' => $q->customer_id, 'phone' => $q->phone, 'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'quotation',
            'message' => $this->message, 'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
