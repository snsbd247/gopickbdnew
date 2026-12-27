<?php

namespace App\Jobs;

use App\Models\BackupUpload;
use App\Services\Backup\OffsiteBackup;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** ব্যাকআপের পরের টুকরোটা Google Drive-এ; বাকি থাকলে নিজেকে আবার কিউতে দেয় */
class UploadBackup implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public int $id) {}

    public function handle(OffsiteBackup $b): void
    {
        $row = BackupUpload::find($this->id);
        if (! $row || $row->status === 'done' || ! $b->ready()) {
            return;
        }
        try {
            if ($b->sendSlice($row)) {
                self::dispatch($row->id);

                return;
            }
            rescue(fn () => $b->prune(), report: true);
        } catch (Throwable $e) {
            report($e);
            $tries = $row->tries + 1;
            $row->update(['tries' => $tries, 'error' => mb_substr($e->getMessage(), 0, 290), 'status' => $tries >= OffsiteBackup::MAX_TRIES ? 'failed' : 'pending']);
            if ($tries < OffsiteBackup::MAX_TRIES) {
                self::dispatch($row->id)->delay(now()->addMinutes(5 * $tries));
            }
        }
    }
}
