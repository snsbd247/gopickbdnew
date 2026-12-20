<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\WarrantyClaim;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** ওয়ারেন্টি ক্লেইমের খবর কাস্টমারকে SMS-এ (queue — বাইরের API কল; মডিউল serials) */
class SendWarrantySms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $claimId, public string $message, public string $kind = 'received') {}

    public function handle(SmsManager $sms): void
    {
        $c = WarrantyClaim::find($this->claimId);
        if (! $c || ! preg_match('/^01\d{9}$/', (string) $c->phone)) {
            return;
        }
        $r = $sms->deliver($c->phone, $this->message);
        NotificationLog::create([
            'order_id' => $c->order_id, 'customer_id' => $c->customer_id, 'phone' => $c->phone,
            'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'warranty_'.$this->kind, 'message' => $this->message,
            'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
