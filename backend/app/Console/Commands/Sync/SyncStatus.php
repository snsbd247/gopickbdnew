<?php

namespace App\Console\Commands\Sync;

use App\Sync\Agent;
use App\Sync\Node;
use Illuminate\Console\Command;

class SyncStatus extends Command
{
    protected $signature = 'sync:status';

    protected $description = 'Show offline-sync status of this computer';

    public function handle(): int
    {
        $this->line('Role: '.(Node::role() ?? 'off').'   version '.Node::version().'   schema '.Node::schema());
        if (Node::isLocal()) {
            $this->line('Branch: '.Node::get('branch_name').' ('.Node::get('branch_code').')   main site: '.Node::get('cloud_url'));
            $this->line('Last OK: '.(Agent::state('last_ok_at') ?? 'never').'   last error: '.(Agent::state('last_error') ?? '-'));
            $this->line('Waiting to send: '.Agent::pending());
        }
        if (Node::isCloud()) {
            foreach (\App\Models\SyncDevice::with('branch')->get() as $d) {
                $this->line(sprintf('#%d %s [%s] slot %d  last seen %s  pending %d', $d->id, $d->name, $d->branch?->code, $d->slot, $d->last_seen_at ?? 'never', $d->pending));
            }
        }

        return self::SUCCESS;
    }
}
