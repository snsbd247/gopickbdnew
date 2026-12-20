<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Services\Push\WebPush;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** একটা ফোনে push (payload ছাড়া — ফোন জেগে বার্তা আনে)। অনুমতি উঠে গেলে (404/410) বা বারবার ব্যর্থ হলে সাবস্ক্রিপশন মুছে যায়। */
class SendPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $subscriptionId) {}

    public function handle(WebPush $push): void
    {
        $s = PushSubscription::find($this->subscriptionId);
        if (! $s) {
            return;
        }
        try {
            $status = $push->send($s);
        } catch (\Throwable $e) {
            report($e);
            $status = 0;
        }
        if (in_array($status, [404, 410], true)) {
            $s->delete();

            return;
        }
        if ($status >= 200 && $status < 300) {
            $s->forceFill(['failures' => 0, 'last_push_at' => now()])->save();

            return;
        }
        $s->increment('failures');
        if ($s->failures >= 5) {
            $s->delete();
        }
    }
}
