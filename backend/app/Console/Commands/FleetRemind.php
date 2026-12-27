<?php

namespace App\Console\Commands;

use App\Services\Fleet\Fleet;
use Illuminate\Console\Command;

class FleetRemind extends Command
{
    protected $signature = 'fleet:remind';

    protected $description = 'নিজেদের গাড়ির কাগজ শেষ হওয়ার আগে জানায়';

    public function handle(Fleet $s): int
    {
        $this->info($s->remind().' done');

        return self::SUCCESS;
    }
}
