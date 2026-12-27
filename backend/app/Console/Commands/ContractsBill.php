<?php

namespace App\Console\Commands;

use App\Services\Contracts\Contracts;
use Illuminate\Console\Command;

class ContractsBill extends Command
{
    protected $signature = 'contracts:bill';
    protected $description = 'Make the bills of service contracts that are due today, and warn before a contract ends';

    public function handle(Contracts $c): int
    {
        $this->info($c->run().' bills made');

        return self::SUCCESS;
    }
}
