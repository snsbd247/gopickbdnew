<?php

namespace App\Console\Commands;

use App\Services\Courier\CourierManager;
use Illuminate\Console\Command;

class SyncCourierStatus extends Command
{
    protected $signature = 'couriers:sync';

    protected $description = 'Pull latest parcel status from Pathao/Steadfast for open shipments';

    public function handle(CourierManager $couriers): int
    {
        $this->info('Updated '.$couriers->syncPending().' shipment(s).');

        return self::SUCCESS;
    }
}
