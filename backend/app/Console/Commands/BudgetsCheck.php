<?php

namespace App\Console\Commands;

use App\Services\Budget\Budgets;
use Illuminate\Console\Command;

class BudgetsCheck extends Command
{
    protected $signature = 'budgets:check';

    protected $description = 'খরচ বাজেটের ৮০% বা ১০০% পার হলে জানায়';

    public function handle(Budgets $s): int
    {
        $this->info($s->check().' done');

        return self::SUCCESS;
    }
}
