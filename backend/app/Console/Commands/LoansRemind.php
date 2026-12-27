<?php

namespace App\Console\Commands;

use App\Services\Loans\Loans;
use Illuminate\Console\Command;

class LoansRemind extends Command
{
    protected $signature = 'loans:remind';

    protected $description = 'ঋণের কিস্তির আগে আর দেরি হলে জানায়';

    public function handle(Loans $s): int
    {
        $this->info($s->remind().' done');

        return self::SUCCESS;
    }
}
