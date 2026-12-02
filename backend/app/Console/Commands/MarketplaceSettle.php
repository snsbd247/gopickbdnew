<?php

namespace App\Console\Commands;

use App\Models\Vendor;
use App\Services\Marketplace\VendorService;
use Illuminate\Console\Command;

/** ভেন্ডরের আয় ওয়ালেটে (হোল্ডের দিন পার হলে) — প্রতিদিন scheduler থেকে (ফেজ ১৫) */
class MarketplaceSettle extends Command
{
    protected $signature = 'marketplace:settle {--vendor= : Only this vendor id} {--all : Ignore the holding days}';

    protected $description = 'Move vendor earnings past the holding period into vendor wallets';

    public function handle(VendorService $svc): int
    {
        if (! VendorService::on()) {
            $this->info('Multi-vendor module is off.');

            return self::SUCCESS;
        }
        $vendor = $this->option('vendor') ? Vendor::findOrFail($this->option('vendor')) : null;
        $n = $svc->settle($vendor, (bool) $this->option('all'));
        $this->info("Settled {$n} vendor(s).");

        return self::SUCCESS;
    }
}
