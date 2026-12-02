<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * ডাটাবেজ ব্যাকআপ (mysqldump → .sql.gz), সাথে চাইলে আপলোড করা ছবির zip।
 * - storage/app/backups-এ থাকে, BACKUP_KEEP_DAYS দিনের পুরনো মুছে যায়।
 * - সার্ভারের বাইরে রাখার জন্য: BACKUP_MAIL_TO দিলে ছোট (≤ ১৫MB) DB ব্যাকআপ ইমেইলে যায়।
 * - পাসওয়ার্ড কমান্ড লাইনে যায় না (MYSQL_PWD env), তাই সার্ভারের প্রসেস লিস্টে দেখা যায় না।
 */
class BackupRun extends Command
{
    protected $signature = 'backup:run {--with-uploads : আপলোড করা ছবিও zip করবে} {--no-mail : ইমেইল পাঠাবে না}';
    protected $description = 'Back up the database (and optionally uploads), prune old backups';

    public const MAIL_LIMIT = 15 * 1024 * 1024;

    public function handle(): int
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $stamp = now()->format('Y-m-d_His');

        try {
            $db = $this->dumpDatabase($dir.'/db-'.$stamp.'.sql.gz');
            $this->info('Database: '.basename($db).' ('.number_format(filesize($db) / 1024).' KB)');

            if ($this->option('with-uploads')) {
                $zip = $this->zipUploads($dir.'/uploads-'.$stamp.'.zip');
                $zip && $this->info('Uploads: '.basename($zip));
            }
        } catch (Throwable $e) {
            report($e);
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->prune($dir);

        $to = config('backup.mail_to');
        if ($to && ! $this->option('no-mail')) {
            if (filesize($db) <= self::MAIL_LIMIT) {
                Mail::raw(\App\Support\Brand::name().' database backup '.$stamp, fn ($m) => $m->to($to)
                    ->subject(\App\Support\Brand::name().' backup '.$stamp)->attach($db));
                $this->info('Mailed to backup address.');
            } else {
                $this->warn('Backup too large to email — download it from cPanel.');
            }
        }

        return self::SUCCESS;
    }

    private function dumpDatabase(string $target): string
    {
        $c = config('database.connections.'.config('database.default'));
        if (($c['driver'] ?? null) !== 'mysql' && ($c['driver'] ?? null) !== 'mariadb') {
            throw new RuntimeException('Only MySQL/MariaDB backups are supported.');
        }

        $sql = $target.'.tmp';
        $result = Process::env(['MYSQL_PWD' => (string) ($c['password'] ?? '')])->timeout(600)->run([
            config('backup.mysqldump', 'mysqldump'),
            '--host='.$c['host'], '--port='.$c['port'], '--user='.$c['username'],
            '--single-transaction', '--quick', '--routines', '--no-tablespaces',
            '--default-character-set=utf8mb4', '--result-file='.$sql, $c['database'],
        ]);
        if (! $result->successful() || ! is_file($sql) || filesize($sql) === 0) {
            @unlink($sql);
            throw new RuntimeException('mysqldump failed: '.trim($result->errorOutput() ?: $result->output()));
        }

        $in = fopen($sql, 'rb');
        $out = gzopen($target, 'wb6');
        while (! feof($in)) {
            gzwrite($out, fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);
        unlink($sql);

        return $target;
    }

    private function zipUploads(string $target): ?string
    {
        $root = storage_path('app/public');
        if (! is_dir($root) || ! class_exists(ZipArchive::class)) {
            return null;
        }
        $zip = new ZipArchive;
        $zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (File::allFiles($root) as $f) {
            $zip->addFile($f->getPathname(), $f->getRelativePathname());
        }
        $zip->close();

        return $target;
    }

    private function prune(string $dir): void
    {
        $cutoff = now()->subDays((int) config('backup.keep_days', 14))->getTimestamp();
        foreach (File::files($dir) as $f) {
            if ($f->getMTime() < $cutoff) {
                File::delete($f->getPathname());
            }
        }
    }
}
