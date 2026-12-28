<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Backup\OffsiteBackup;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * প্রতি ঘণ্টায়: রাতের ব্যাকআপ বাদ পড়লে এখনই নেয় (2026-12-27: আপডেটের সময় maintenance থাকায় ৩টার ব্যাকআপ হয়নি),
 * বাইরে না যাওয়া ফাইল আবার পাঠায়, আর ২ দিন কোনো ব্যাকআপ না হলে বা বাইরে না গেলে মালিককে জানায়।
 */
class BackupCheck extends Command
{
    protected $signature = 'backup:check';
    protected $description = 'Run a missed nightly backup, retry the off-site copy, warn the owner after 2 days';

    public function handle(OffsiteBackup $off): int
    {
        $last = OffsiteBackup::latestLocal();
        if (! $last || filemtime($last) < now()->subHours(25)->getTimestamp()) {
            $this->warn('Last night\'s backup is missing — making one now.');
            $this->call('backup:run');
            clearstatcache();
            $last = OffsiteBackup::latestLocal();
        }
        if ($off->ready()) {
            foreach (['db' => 1, 'uploads' => 7, 'private' => 7] as $kind => $days) {
                $file = OffsiteBackup::latestLocal($kind);
                $row = $file ? \App\Models\BackupUpload::where('file', basename($file))->first() : null;
                // আজকেরটা যায়নি, বা ৩ ঘণ্টা ধরে আটকে আছে
                if ($file && (! $row || ($row->status !== 'done' && $row->updated_at < now()->subHours(3)))) {
                    $off->queue($file, $kind);
                }
            }
        }

        $problem = match (true) {
            ! $last || filemtime($last) < now()->subHours(48)->getTimestamp() => 'No backup of the shop data was made in the last 2 days.',
            $off->ready() && ! ($off->lastDone()?->done_at > now()->subHours(48)) && $this->waitedEnough() => 'The backup did not reach Google Drive in the last 2 days.',
            default => null,
        };
        if ($problem && Cache::add('backup.warned', 1, now()->addHours(23))) {
            $users = User::where('type', User::TYPE_ADMIN)->where('is_active', true)->role(User::ROLE_SUPER_ADMIN)->get();
            Notification::make()->title('Backup problem')->body($problem.' Open Settings → Backup.')->danger()
                ->actions([Action::make('open')->label('Open')->url(\App\Filament\Pages\BackupSettings::getUrl(panel: 'admin'))->markAsRead()])->sendToDatabase($users);
            $this->error($problem);
        }

        return self::SUCCESS;
    }

    /** আজ যুক্ত করলে আজই সতর্কতা নয় */
    private function waitedEnough(): bool
    {
        $since = \App\Models\Setting::where('key', OffsiteBackup::REFRESH)->value('updated_at');

        return $since && \Illuminate\Support\Carbon::parse($since) < now()->subHours(48);
    }
}
