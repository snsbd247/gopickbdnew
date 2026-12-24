<?php

namespace App\Jobs;

use App\Models\AttendanceDevice;
use App\Services\Hrm\Biometric;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** হাজিরা মেশিন থেকে টেনে আনা (মডিউল biometric, পথ pull) — বাইরের সংযোগ তাই queue-তে */
class PullAttendanceDevice implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 300;

    public function __construct(public int $deviceId) {}

    public function uniqueId(): string
    {
        return (string) $this->deviceId;
    }

    public function handle(Biometric $bio): void
    {
        $d = AttendanceDevice::find($this->deviceId);
        if ($d && $d->is_active && $d->mode === 'pull' && Biometric::on()) {
            try {
                $bio->pull($d);
            } catch (\Throwable) {
                // কারণ মেশিনের last_error-এ জমা (তালিকায় দেখায়) — failed_jobs ভরানো নয়, ৫ মিনিট পরে আবার
            }
        }
    }
}
