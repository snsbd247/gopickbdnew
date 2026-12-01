<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Services\Notification\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** WhatsApp পাঠানোর ১০ মিনিট পরেও 'delivered' webhook না এলে SMS পাঠায় */
class CheckWhatsAppDelivery implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $logId) {}

    public function handle(NotificationService $notifications): void
    {
        $log = NotificationLog::find($this->logId);
        if ($log && $log->status === 'sent') {
            $notifications->smsFallback($log);
        }
    }
}
