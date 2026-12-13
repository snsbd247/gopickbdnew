<?php

namespace App\Console\Commands\Sync;

use App\Sync\Agent;
use App\Sync\Files;
use App\Sync\Node;
use Illuminate\Console\Command;

/** শাখার কম্পিউটারকে মূল সাইটের সাথে জোড়া + প্রথম ডেটা নামানো (plan.md §১৪.ছ) */
class SyncPair extends Command
{
    protected $signature = 'sync:pair {url : Main site address, e.g. https://shop.com} {code : Pairing code from Settings → Offline sync} {--force : Pair again even if already paired}';

    protected $description = 'Pair this branch computer with the main site and download the starting data';

    public function handle(): int
    {
        if (Node::isLocal() && ! $this->option('force')) {
            $this->error('This computer is already paired ('.Node::get('branch_name').'). Use --force to pair again (local data is replaced).');

            return self::FAILURE;
        }
        if (Node::isCloud()) {
            $this->error('This is the main site — pairing runs on a branch computer.');

            return self::FAILURE;
        }
        try {
            $d = Agent::pair((string) $this->argument('url'), (string) $this->argument('code'));
            $this->info("Paired: {$d['name']} → branch {$d['branch_name']} ({$d['branch_code']}). Downloading data...");
            Agent::bootstrap(fn ($m) => $this->line('  '.$m));
            try {
                $this->line('  pictures: '.Files::fetch(5000));
            } catch (\Throwable $e) {
                $this->warn('  Pictures will be downloaded later: '.$e->getMessage());
            }
            $this->info('Done. This computer now works for branch '.$d['branch_name'].' — sync runs every minute.');
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
