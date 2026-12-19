<?php

namespace App\Console\Commands;

use App\Services\Subscription\Subscriptions;
use Illuminate\Console\Command;

/** Subscription: যাদের তারিখ এসেছে তাদের নতুন অর্ডার (দৈনিক, শুধু মূল সাইটে) */
class SubscriptionsRun extends Command
{
    protected $signature = 'subscriptions:run';

    protected $description = 'Place the orders of subscriptions that are due today (Pre-order & subscription module)';

    public function handle(Subscriptions $subs): int
    {
        [$placed, $failed] = $subs->runDue();
        $this->info("Placed: $placed, not placed: $failed");

        return self::SUCCESS;
    }
}
