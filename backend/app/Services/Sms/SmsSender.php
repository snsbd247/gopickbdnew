<?php

namespace App\Services\Sms;

/** SMS পাঠানোর ইন্টারফেস — ফেজ ৫-এ BulkSMSBD / GreenWeb ড্রাইভার যোগ হবে */
interface SmsSender
{
    /** @return bool পাঠানো সফল কিনা */
    public function send(string $phone, string $message): bool;
}
