<?php

namespace App\Console\Commands;

use App\Services\Emi\Emi;
use Illuminate\Console\Command;

/** কিস্তি: দেরির জরিমানা আর আগের দিনের SMS */
class EmiRun extends Command
{
    protected $signature = 'emi:run';

    protected $description = 'Add late fines and queue instalment SMS';

    public function handle(Emi $emi): int
    {
        $n = $emi->daily();
        $this->info('Fines: '.$n['fines'].', SMS: '.$n['sms']);

        return self::SUCCESS;
    }
}
