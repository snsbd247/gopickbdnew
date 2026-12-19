<?php

namespace App\Jobs;

use App\Models\AutoCall;
use App\Services\AutoCall\AutoCallService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** কল সার্ভিসকে কল করতে বলা (বাইরের API তাই queue-তে — CLAUDE.md) */
class PlaceAutoCall implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $autoCallId) {}

    public function handle(AutoCallService $calls): void
    {
        $c = AutoCall::find($this->autoCallId);
        if ($c) {
            $calls->place($c);
        }
    }
}
