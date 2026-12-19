<?php

namespace App\Services\AutoCall;

/** কল সার্ভিসের ড্রাইভার (মালিক যেটা বাছাই করবেন, সেটার ড্রাইভার এই ইন্টারফেসে) */
interface VoiceCaller
{
    /**
     * কল শুরু করো। ফল পরে webhook-এ আসে (`/api/webhooks/auto-call`)।
     *
     * @return array{ok: bool, ref: ?string, error: ?string}
     */
    public function call(string $phone, string $message, string $reference): array;
}
