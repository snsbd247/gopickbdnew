<?php

namespace App\Console\Commands;

use App\Services\Feedback\Feedback;
use Illuminate\Console\Command;

/** ডেলিভারির পর ফিডব্যাকের SMS (মডিউল feedback) */
class FeedbackSend extends Command
{
    protected $signature = 'feedback:send';

    protected $description = 'Ask customers for feedback some hours after delivery (SMS link)';

    public function handle(Feedback $svc): int
    {
        $this->info($svc->run().' SMS queued.');

        return self::SUCCESS;
    }
}
