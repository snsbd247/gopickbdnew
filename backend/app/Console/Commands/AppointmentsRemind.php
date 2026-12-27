<?php

namespace App\Console\Commands;

use App\Services\Appointments\Appointments;
use Illuminate\Console\Command;

class AppointmentsRemind extends Command
{
    protected $signature = 'appointments:remind';
    protected $description = 'Send SMS reminders for coming appointments';

    public function handle(Appointments $a): int
    {
        $this->info($a->remind().' reminders queued');

        return self::SUCCESS;
    }
}
