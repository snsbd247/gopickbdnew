<?php

namespace App\Console\Commands;

use App\Jobs\PullAttendanceDevice;
use App\Models\AttendanceDevice;
use App\Services\Hrm\Biometric;
use Illuminate\Console\Command;

/** pull-মোডের হাজিরা মেশিনগুলো queue-তে (৫ মিনিট পরপর, routes/console.php) */
class BiometricPull extends Command
{
    protected $signature = 'biometric:pull';

    protected $description = 'Queue a read of every active "server reads the machine" attendance device';

    public function handle(): int
    {
        if (! Biometric::on()) {
            return self::SUCCESS;
        }
        AttendanceDevice::where('is_active', true)->where('mode', 'pull')->whereNotNull('host')->pluck('id')
            ->each(fn ($id) => PullAttendanceDevice::dispatch((int) $id));

        return self::SUCCESS;
    }
}
