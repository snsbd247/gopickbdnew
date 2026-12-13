<?php

namespace App\Console\Commands\Sync;

use App\Sync\Agent;
use App\Sync\Files;
use App\Sync\Node;
use Illuminate\Console\Command;

/** এক দফা সিংক (scheduler প্রতি মিনিটে চালায়) */
class SyncRun extends Command
{
    protected $signature = 'sync:run';

    protected $description = 'Branch computer: send local changes to the main site and fetch its changes';

    public function handle(): int
    {
        if (! Node::isLocal()) {
            $this->line('Not a branch computer — nothing to do.');

            return self::SUCCESS;
        }
        $r = Agent::run();
        $r['ok']
            ? $this->info("Synced: sent {$r['pushed']}, received {$r['pulled']}")
            : $this->warn('Offline / failed: '.$r['error'].' — will retry.');
        if ($r['ok']) {
            try {
                Files::fetch();
            } catch (\Throwable $e) {
                $this->warn('Pictures: '.$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
