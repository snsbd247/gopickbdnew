<?php

namespace App\Console\Commands;

use App\Services\Accounting\FixedAssets;
use Illuminate\Console\Command;

/** Fixed assets: শেষ হওয়া মাসগুলোর অবচয় হিসাবে (মডিউল fixed_assets) */
class AssetsDepreciate extends Command
{
    protected $signature = 'assets:depreciate';

    protected $description = 'Post monthly depreciation of fixed assets for every finished month';

    public function handle(FixedAssets $svc): int
    {
        $this->info($svc->runDue().' depreciation entries posted.');

        return self::SUCCESS;
    }
}
