<?php

namespace App\Jobs;

use App\Models\PathaoLocation;
use App\Services\Courier\PathaoDriver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pathao-র জেলা (city) আর থানা (zone) তালিকা নতুন করে DB-তে আনা (v1.17.0)।
 * এরিয়া আনা হয় যখন পপ-আপে থানা বাছা হয় (৫০০+ থানার জন্য আগেভাগে কল নয়)।
 */
class RefreshPathaoLocations implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function handle(PathaoDriver $pathao): void
    {
        if (! $pathao->configured()) {
            return;
        }
        PathaoLocation::query()->delete();
        foreach (array_keys($pathao->locations('city')) as $cityId) {
            $pathao->locations('zone', (int) $cityId);
            usleep(150_000); // Pathao-কে একসাথে অনেক কল নয়
        }
    }
}
