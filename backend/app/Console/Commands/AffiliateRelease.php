<?php

namespace App\Console\Commands;

use App\Services\Affiliate\Affiliates;
use Illuminate\Console\Command;

/** ফেরতের সময় পার হওয়া affiliate কমিশন → তোলা যায় (দৈনিক, routes/console.php) */
class AffiliateRelease extends Command
{
    protected $signature = 'affiliate:release';

    protected $description = 'Make delivered affiliate commissions available after the return window';

    public function handle(Affiliates $aff): int
    {
        if (Affiliates::on()) {
            $this->info($aff->release().' commission(s) now available.');
        }

        return self::SUCCESS;
    }
}
