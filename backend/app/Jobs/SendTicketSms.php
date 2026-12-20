<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\NotificationLog;
use App\Models\Ticket;
use App\Services\Sms\SmsManager;
use App\Models\DemoRecord;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Helpdesk: স্টাফের উত্তরের খবর কাস্টমারকে SMS-এ (queue — বাইরের API কল) */
class SendTicketSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $ticketId, public string $message) {}

    public function handle(SmsManager $sms): void
    {
        $t = Ticket::find($this->ticketId);
        if (! $t || ! preg_match('/^01\d{9}$/', (string) $t->phone)) {
            return;
        }
        if ($t->customer_id && ($c = Customer::find($t->customer_id)) && DemoRecord::has($c)) {
            return; // ডেমো কাস্টমারের নম্বরে কখনো SMS নয়
        }
        $r = $sms->deliver($t->phone, $this->message);
        NotificationLog::create([
            'order_id' => $t->order_id, 'customer_id' => $t->customer_id, 'phone' => $t->phone,
            'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'helpdesk_reply', 'message' => $this->message,
            'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
