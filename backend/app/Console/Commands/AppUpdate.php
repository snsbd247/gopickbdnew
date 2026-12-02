<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * নতুন ভার্শনের ফাইল বসানোর পর প্রতিটা ক্লায়েন্ট-ইনস্টলে চালাতে হয় (ফেজ ৯):
 *   php artisan app:update
 * সাইট maintenance-এ নেয় → মাইগ্রেশন → Filament asset → ক্যাশ নতুন করে → সাইট চালু।
 * কোনো ধাপ ব্যর্থ হলেও সাইট আবার চালু হয়, আর ভুলটা দেখায়। ডাটা মোছে না।
 */
class AppUpdate extends Command
{
    protected $signature = 'app:update {--no-maintenance : Do not put the site in maintenance mode}';

    protected $description = 'Apply a new release: migrate, publish assets, rebuild caches';

    public function handle(): int
    {
        $this->info('Updating to version '.config('app.version').' …');
        $down = ! $this->option('no-maintenance');
        if ($down) {
            Artisan::call('down', ['--retry' => 15]);
        }

        try {
            $steps = [['migrate', ['--force' => true]], ['filament:assets', []], ['optimize:clear', []], ['optimize', []], ['filament:optimize', []]];
            if (app()->runningUnitTests()) {
                $steps = array_slice($steps, 0, 1); // টেস্টে ক্যাশ ফাইল বানানো যাবে না (testing config ক্যাশ হয়ে যেত)
            }
            foreach ($steps as [$cmd, $args]) {
                $this->line("  → {$cmd}");
                $code = Artisan::call($cmd, $args);
                if ($code !== 0) {
                    $this->error(trim(Artisan::output()));

                    return self::FAILURE;
                }
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            if ($down) {
                Artisan::call('up');
            }
        }

        app(\App\Services\Accounting\ChartOfAccounts::class)->ensure(); // নতুন ডিফল্ট হিসাব (থাকলে কিছু করে না)
        $this->info('Done. Version '.config('app.version').' is live.');

        return self::SUCCESS;
    }
}
