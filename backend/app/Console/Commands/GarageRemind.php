<?php

namespace App\Console\Commands;

use App\Services\Garage\Reminders;
use Illuminate\Console\Command;

/** গ্যারেজ: সার্ভিস আর কাগজের মেয়াদের SMS (সেটিং চালু থাকলে; শুধু মূল সাইটে) */
class GarageRemind extends Command
{
    protected $signature = 'garage:remind';

    protected $description = 'Queue SMS reminders for vehicle service, fitness, tax token and insurance';

    public function handle(Reminders $r): int
    {
        $this->info('Queued: '.$r->runAuto());

        return self::SUCCESS;
    }
}
