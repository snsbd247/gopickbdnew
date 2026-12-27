<?php

namespace App\Console\Commands;

use App\Services\Membership\Membership;
use Illuminate\Console\Command;

/** সব মেম্বারের ধাপ আবার হিসাব (মেয়াদের পুরনো কেনাকাটা বাদ পড়ে) */
class MembershipTiers extends Command
{
    protected $signature = 'membership:tiers';

    protected $description = 'Work out the tier of every member again';

    public function handle(Membership $m): int
    {
        $this->info('Changed: '.$m->refreshAll());

        return self::SUCCESS;
    }
}
