<?php

namespace App\Console\Commands;

use App\Jobs\RefreshPathaoLocations;
use App\Models\PathaoLocation;
use App\Services\Courier\PathaoDriver;
use Illuminate\Console\Command;

/** Pathao-র জেলা/থানা তালিকা নতুন করে আনা — queue job দিয়ে (--now দিলে এখনই) */
class PathaoLocations extends Command
{
    protected $signature = 'pathao:locations {--now : Run immediately instead of queueing}';

    protected $description = 'Refresh the cached Pathao city and zone lists';

    public function handle(PathaoDriver $pathao): int
    {
        if (! $pathao->configured()) {
            $this->warn('Pathao is not configured (Settings → Payment & messaging → Couriers).');

            return self::SUCCESS;
        }
        if ($this->option('now')) {
            RefreshPathaoLocations::dispatchSync();
            $this->info(PathaoLocation::where('type', 'city')->count().' cities, '.PathaoLocation::where('type', 'zone')->count().' zones saved.');
        } else {
            RefreshPathaoLocations::dispatch();
            $this->info('Queued.');
        }

        return self::SUCCESS;
    }
}
