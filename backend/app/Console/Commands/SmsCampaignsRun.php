<?php

namespace App\Console\Commands;

use App\Services\Campaigns\Campaigns;
use Illuminate\Console\Command;

/** SMS ক্যাম্পেইন: পরের কয়েকজন queue-তে */
class SmsCampaignsRun extends Command
{
    protected $signature = 'sms:campaigns';

    protected $description = 'Queue the next SMS of running campaigns';

    public function handle(Campaigns $c): int
    {
        $this->info('Queued: '.$c->tick());

        return self::SUCCESS;
    }
}
