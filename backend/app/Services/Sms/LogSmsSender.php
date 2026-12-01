<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** ডেভেলপমেন্ট/টেস্টে SMS শুধু লগে লেখে (আসল SMS যায় না) */
class LogSmsSender implements SmsSender
{
    /** @var array<int, array{phone:string, message:string}> টেস্টে যাচাইয়ের জন্য */
    public static array $sent = [];

    public function send(string $phone, string $message): bool
    {
        self::$sent[] = ['phone' => $phone, 'message' => $message];
        Log::channel(config('logging.default'))->info('[SMS:log] '.$phone.' — '.$message);

        return true;
    }
}
