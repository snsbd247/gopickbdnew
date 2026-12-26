<?php

namespace App\Jobs;

use App\Models\DemoRecord;
use App\Models\NotificationLog;
use App\Models\RepairJob;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** মেরামতের খবর কাস্টমারকে SMS-এ (queue — বাইরের API কল) */
class SendRepairSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $jobId, public string $message) {}

    public function handle(SmsManager $sms): void
    {
        $j = RepairJob::with('customer')->find($this->jobId);
        if (! $j || ($j->customer && DemoRecord::has($j->customer))) {
            return; // ডেমো কাস্টমারের নম্বরে কখনো SMS নয়
        }
        $r = $sms->deliver($j->phone, $this->message);
        NotificationLog::create([
            'customer_id' => $j->customer_id, 'phone' => $j->phone, 'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'repair',
            'message' => $this->message, 'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
