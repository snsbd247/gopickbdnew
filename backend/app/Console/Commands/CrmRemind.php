<?php

namespace App\Console\Commands;

use App\Services\Crm\Crm;
use Illuminate\Console\Command;

class CrmRemind extends Command
{
    protected $signature = 'crm:remind';

    protected $description = 'আজ যেসব লিডে ফোন করার কথা, দায়িত্বে থাকা স্টাফকে জানায়';

    public function handle(Crm $s): int
    {
        $this->info($s->remind().' done');

        return self::SUCCESS;
    }
}
