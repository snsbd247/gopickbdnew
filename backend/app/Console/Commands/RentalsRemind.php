<?php

namespace App\Console\Commands;

use App\Services\Rentals\Rentals;
use Illuminate\Console\Command;

class RentalsRemind extends Command
{
    protected $signature = 'rentals:remind';

    protected $description = 'সময়মতো ফেরত না আসা ভাড়া জানায়';

    public function handle(Rentals $s): int
    {
        $this->info($s->remind().' done');

        return self::SUCCESS;
    }
}
