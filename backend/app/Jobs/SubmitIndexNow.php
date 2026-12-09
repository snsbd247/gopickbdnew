<?php

namespace App\Jobs;

use App\Services\Seo\IndexNow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** বদলানো পেজগুলোর URL IndexNow-এ পাঠানো (Bing ইত্যাদি সাথে সাথে আবার পড়ে) */
class SubmitIndexNow implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [120, 900];

    /** @param  array<int, string>  $urls */
    public function __construct(public array $urls) {}

    public function handle(IndexNow $indexNow): void
    {
        if (! $indexNow->enabled()) {
            return;
        }
        $indexNow->submit($this->urls);
    }
}
