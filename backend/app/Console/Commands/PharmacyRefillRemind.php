<?php

namespace App\Console\Commands;

use App\Services\Pharmacy\Refills;
use Illuminate\Console\Command;

/** ফার্মেসি: নিয়মিত ওষুধ শেষ হওয়ার আগে SMS (সম্মতি আর সেটিং থাকলে; ওষুধের নাম ছাড়া) */
class PharmacyRefillRemind extends Command
{
    protected $signature = 'pharmacy:refill-remind';

    protected $description = 'Queue refill reminder SMS for regular patients who agreed';

    public function handle(Refills $r): int
    {
        $this->info('Queued: '.$r->runAuto());

        return self::SUCCESS;
    }
}
