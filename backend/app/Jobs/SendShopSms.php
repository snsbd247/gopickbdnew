<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\DemoRecord;
use App\Models\NotificationLog;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** একটা নম্বরে একটা SMS + লগ (queue — বাইরের API কল)। নতুন মডিউলগুলোর সাধারণ পথ (v1.50.0) */
class SendShopSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param  string  $key  notification_logs.template_key (যেমন appointment, contract_bill) */
    public function __construct(public string $phone, public string $message, public string $key) {}

    public function handle(SmsManager $sms): void
    {
        if (\App\Sync\Node::isLocal()) {
            return; // শাখার PC থেকে বাইরে কিছু যায় না
        }
        $c = Customer::where('phone', $this->phone)->first();
        if ($c && (DemoRecord::has($c) || $c->is_blocked)) {
            return; // ডেমো কাস্টমারের নম্বরে কখনো SMS নয়
        }
        $r = $sms->deliver($this->phone, $this->message);
        NotificationLog::create([
            'customer_id' => $c?->id, 'phone' => $this->phone, 'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => $this->key,
            'message' => $this->message, 'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
