<?php

namespace App\Console\Commands;

use App\Services\Report\OwnerReport;
use Illuminate\Console\Command;

/** মালিকের দৈনিক রিপোর্ট: সময় হলে আজকেরটা পাঠায় (দিনে একবার); --test = এখনই, দিনের হিসাব না ধরে */
class OwnerReportSend extends Command
{
    protected $signature = 'owner-report:send {--test : Send now even if already sent today}';

    protected $description = 'Send the owner daily report (SMS/WhatsApp/email) when its time has come';

    public function handle(OwnerReport $report): int
    {
        if ($this->option('test') ? ! OwnerReport::on() : ! $report->due()) {
            return self::SUCCESS;
        }
        $r = $report->send(test: (bool) $this->option('test'));
        $this->info('Queued for '.$r['phones'].' phone(s)'.($r['email'] ? ' and email' : '').'.');

        return self::SUCCESS;
    }
}
