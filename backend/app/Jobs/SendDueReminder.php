<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\NotificationLog;
use App\Services\Due\DueBook;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Due book: বাকির SMS রিমাইন্ডার (queue-তে — বাইরের API কল, শুধু মূল সাইটে) */
class SendDueReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $customerId, public string $kind = 'manual', public ?int $byUserId = null) {}

    public function handle(SmsManager $sms, DueBook $book): void
    {
        $c = Customer::find($this->customerId);
        if (! $c || $book->cannotRemind($c) !== null) {
            return; // এর মধ্যে শোধ হয়ে গেছে / ডেমো / শাখার PC
        }
        $message = $book->message($c);
        $r = $sms->deliver($c->phone, $message);
        NotificationLog::create([
            'order_id' => null, 'customer_id' => $c->id, 'phone' => $c->phone,
            'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => DueBook::TEMPLATE_KEY, 'message' => $message,
            'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
