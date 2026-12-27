<?php

namespace App\Jobs;

use App\Models\DemoRecord;
use App\Models\NotificationLog;
use App\Models\Vehicle;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** গাড়ির মালিককে সার্ভিস বা কাগজের মেয়াদের রিমাইন্ডার SMS (queue — বাইরের API কল) */
class SendGarageSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $vehicleId, public string $message) {}

    public function handle(SmsManager $sms): void
    {
        $c = Vehicle::with('customer')->find($this->vehicleId)?->customer;
        if (! $c || DemoRecord::has($c)) {
            return; // ডেমো কাস্টমারের নম্বরে কখনো SMS নয়
        }
        $r = $sms->deliver($c->phone, $this->message);
        NotificationLog::create([
            'customer_id' => $c->id, 'phone' => $c->phone, 'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'garage_reminder',
            'message' => $this->message, 'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
