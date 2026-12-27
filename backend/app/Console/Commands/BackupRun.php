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
 * - Google Drive যুক্ত থাকলে (Settings → Backup) তালা দেয়া কপি সেখানেও যায় (OffsiteBackup)।
 * - পাসওয়ার্ড কমান্ড লাইনে যায় না (MYSQL_PWD env), তাই সার্ভারের প্রসেস লিস্টে দেখা যায় না।
 */
class BackupRun extends Command
{
    protected $signature = 'backup:run {--with-uploads : Also zip uploaded images} {--no-mail : Do not send email}';
    protected $description = 'Back up the database (and optionally uploads), prune old backups';

    public const MAIL_LIMIT = 15 * 1024 * 1024;

    public function handle(): int
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $stamp = now()->format('Y-m-d_His');

        try {
            $db = $this->dumpDatabase($dir.'/db-'.$stamp.'.sql.gz');
            @chmod($db, 0600); // শুধু অ্যাকাউন্টের মালিক পড়তে পারে
            $this->info('Database: '.basename($db).' ('.number_format(filesize($db) / 1024).' KB)');

            $off = app(\App\Services\Backup\OffsiteBackup::class); // Google Drive (v1.49.0) — যুক্ত থাকলে job-এ যায়
            rescue(fn () => $off->queue($db, 'db'), report: true);
            if ($this->option('with-uploads')) {
                $zip = $this->zipUploads($dir.'/uploads-'.$stamp.'.zip');
                $zip && $this->info('Uploads: '.basename($zip));
                $zip && rescue(fn () => $off->queue($zip, 'uploads'), report: true);
            }
        } catch (Throwable $e) {
            report($e);
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->prune($dir);

        $to = config('backup.mail_to');
        if ($to && ! $this->option('no-mail')) {
            $enc = $this->encryptedCopy($db, (string) config('backup.zip_password'));
            if (! $enc) {
                Mail::raw(\App\Support\Brand::name().' backup '.$stamp.' was made on the server. Set BACKUP_ZIP_PASSWORD to also receive an encrypted copy by email.',
                    fn ($m) => $m->to($to)->subject(\App\Support\Brand::name().' backup '.$stamp));
                $this->warn('No BACKUP_ZIP_PASSWORD — backup not attached to the email.');
            } elseif (filesize($enc) <= self::MAIL_LIMIT) {
                Mail::raw(\App\Support\Brand::name().' database backup '.$stamp.' (encrypted zip).', fn ($m) => $m->to($to)
                    ->subject(\App\Support\Brand::name().' backup '.$stamp)->attach($enc));
                $this->info('Mailed (encrypted) to backup address.');
                @unlink($enc);
            } else {
                @unlink($enc);
                $this->warn('Backup too large to email — download it from cPanel.');
            }
        }

        return self::SUCCESS;
    }

    /** ডাম্পের AES-256 পাসওয়ার্ড-জিপ (ইমেইলের জন্য); পাসওয়ার্ড বা ZipArchive না থাকলে null */
    private function encryptedCopy(string $file, string $password): ?string
    {
        if ($password === '' || ! class_exists(ZipArchive::class)) {
            return null;
        }
        $target = $file.'.zip';
        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return null;
        }
        $name = basename($file);
        $zip->addFile($file, $name);
        $ok = $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password);
        $zip->close();
        if (! $ok) {
            @unlink($target);

            return null;
        }
        @chmod($target, 0600);

        return $target;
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
            // ওয়েবসাইটের ছোট কপি (SmallImage) নিজে আবার তৈরি হয় — ব্যাকআপ বড় করে লাভ নেই
            if (str_starts_with(str_replace('\\', '/', $f->getRelativePathname()), \App\Services\Media\SmallImage::DIR.'/')) {
                continue;
            }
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
