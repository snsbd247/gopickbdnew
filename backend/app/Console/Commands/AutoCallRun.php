<?php

namespace App\Console\Commands;

use App\Services\AutoCall\AutoCallService;
use Illuminate\Console\Command;

/** প্রতি মিনিটে: সময় হওয়া অটো কলগুলো queue-তে দেয়, ঝুলে থাকা কলের ফল না এলে "No answer" ধরে */
class AutoCallRun extends Command
{
    protected $signature = 'autocall:run';

    protected $description = 'Start due order confirmation calls';

    public function handle(AutoCallService $calls): int
    {
        $n = $calls->runDue();
        $t = $calls->expireStale();
        if ($n || $t) {
            $this->info("started {$n}, timed out {$t}");
        }

        return self::SUCCESS;
    }
}
