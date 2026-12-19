<?php

namespace App\Console\Commands;

use App\Services\Due\DueBook;
use Illuminate\Console\Command;

/** Due book: দৈনিক নিজে থেকে বাকির SMS (Settings চালু থাকলে; শুধু মূল সাইটে) */
class DueRemind extends Command
{
    protected $signature = 'due:remind';

    protected $description = 'Queue due reminder SMS for instalments that are due and old dues (Due book)';

    public function handle(DueBook $book): int
    {
        $this->info('Queued: '.$book->runAuto());

        return self::SUCCESS;
    }
}
