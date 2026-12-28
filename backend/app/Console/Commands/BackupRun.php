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
 * - storage/app/backups-এ থাকে, BACKUP_KEEP_DAYS দিনের পুরনো মুছে যায় (শেষ ৩টা DB ব্যাকআপ সবসময় থাকে)।
 * - সাপ্তাহিক: uploads-*.zip (সবার জন্য খোলা ছবি) আর private-*.zip (NID, প্রেসক্রিপশন, CV, চুক্তি; আলাদা, যাতে ভুলে খোলা ফোল্ডারে না পড়ে)।
 * - ফাইল আগে .tmp নামে তৈরি হয়, পুরোটা পড়ে যাচাইয়ের পরে আসল নাম পায়: ডিস্ক ভরে গেলে অর্ধেক ফাইল ব্যাকআপ বলে থেকে যায় না।
 * - সার্ভারের বাইরে রাখার জন্য: BACKUP_MAIL_TO দিলে ছোট (≤ ১৫MB) DB ব্যাকআপ ইমেইলে যায়।
 * - Google Drive যুক্ত থাকলে (Settings → Backup) তালা দেয়া কপি সেখানেও যায় (OffsiteBackup)।
 * - পাসওয়ার্ড কমান্ড লাইনে যায় না (MYSQL_PWD env), তাই সার্ভারের প্রসেস লিস্টে দেখা যায় না।
 */
class BackupRun extends Command
{
    protected $signature = 'backup:run {--with-uploads : Also zip uploaded images} {--no-mail : Do not send email}';
    protected $description = 'Back up the database (and optionally uploads), prune old backups';

    public const MAIL_LIMIT = 15 * 1024 * 1024;

    /** পুরনো হলেও এই কয়টা DB ব্যাকআপ কখনো মোছা হয় না */
    public const KEEP_LAST = 3;

    public function handle(): int
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $stamp = now()->format('Y-m-d_His');
        $this->prune($dir); // আগে জায়গা খালি: ডিস্ক ভরা থাকলে নতুনটা হতোই না, তাই পুরনোও মুছত না

        try {
            $db = $this->dumpDatabase($dir.'/db-'.$stamp.'.sql.gz');
            @chmod($db, 0600); // শুধু অ্যাকাউন্টের মালিক পড়তে পারে
            $this->info('Database: '.basename($db).' ('.number_format(filesize($db) / 1024).' KB)');

            $off = app(\App\Services\Backup\OffsiteBackup::class); // Google Drive (v1.49.0) — যুক্ত থাকলে job-এ যায়
            rescue(fn () => $off->queue($db, 'db'), report: true);
            if ($this->option('with-uploads')) {
                foreach (['uploads' => $this->publicFiles(), 'private' => $this->privateFiles()] as $kind => $files) {
                    $zip = $this->zipFiles($dir.'/'.$kind.'-'.$stamp.'.zip', $files);
                    $zip && $this->info(ucfirst($kind).': '.basename($zip));
                    $zip && rescue(fn () => $off->queue($zip, $kind), report: true);
                }
            }
        } catch (Throwable $e) {
            report($e);
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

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

        $size = filesize($sql);
        $tmp = $target.'.part';
        $in = fopen($sql, 'rb');
        $out = gzopen($tmp, 'wb6');
        while (! feof($in)) {
            gzwrite($out, fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);
        unlink($sql);
        self::finishGz($tmp, $target, $size);

        return $target;
    }

    /** চাপা ফাইল পুরো খুলে মাপ মিলিয়ে তবেই আসল নাম */
    public static function finishGz(string $tmp, string $target, int $size): void
    {
        $read = 0;
        $gz = @gzopen($tmp, 'rb');
        while ($gz && ! gzeof($gz)) {
            $part = gzread($gz, 1 << 20);
            if ($part === false || $part === '') {
                break;
            }
            $read += strlen($part);
        }
        $gz && gzclose($gz);
        if ($size <= 0 || $read !== $size || ! rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException('The backup file is not complete (the disk may be full).');
        }
    }

    /** @return array<string, string> জিপের ভেতরের নাম => ফাইল */
    private function publicFiles(): array
    {
        // ওয়েবসাইটের ছোট কপি (SmallImage) নিজে আবার তৈরি হয় — ব্যাকআপ বড় করে লাভ নেই
        return self::listFiles(storage_path('app/public'), [\App\Services\Media\SmallImage::DIR]);
    }

    /** @return array<string, string> গোপন কাগজ (storage/app/private); সাময়িক ফাইল আর শাখার PC-র নিজের ব্যাকআপ বাদে */
    private function privateFiles(): array
    {
        $files = self::listFiles(storage_path('app/private'), ['local-backups', 'livewire-tmp', 'imports']);
        $out = [];
        foreach ($files as $name => $path) {
            $out['private/'.$name] = $path;
        }
        if (is_file($node = storage_path('app/sync/node.json'))) {
            $out['sync/node.json'] = $node; // শাখার সিংকের পরিচয়
        }

        return $out;
    }

    /** @param string[] $skip এই ফোল্ডারগুলো বাদ */
    private static function listFiles(string $root, array $skip): array
    {
        $out = [];
        foreach (is_dir($root) ? File::allFiles($root) : [] as $f) {
            $name = str_replace('\\', '/', $f->getRelativePathname());
            foreach ($skip as $dir) {
                if (str_starts_with($name, $dir.'/')) {
                    continue 2;
                }
            }
            $out[$name] = $f->getPathname();
        }

        return $out;
    }

    /** @param array<string, string> $files */
    private function zipFiles(string $target, array $files): ?string
    {
        if ($files === [] || ! class_exists(ZipArchive::class)) {
            return null;
        }
        $tmp = $target.'.part';
        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not make '.basename($target).'.');
        }
        foreach ($files as $name => $path) {
            $zip->addFile($path, $name);
        }
        $n = $zip->numFiles;
        if (! $zip->close() || $zip->open($tmp) !== true || $zip->numFiles !== $n) {
            @unlink($tmp);
            throw new RuntimeException(basename($target).' is not complete (the disk may be full).');
        }
        $zip->close();
        @chmod($tmp, 0600);
        rename($tmp, $target);

        return $target;
    }

    private function prune(string $dir): void
    {
        $cutoff = now()->subDays((int) config('backup.keep_days', 14))->getTimestamp();
        $dumps = glob($dir.'/db-*.sql.gz') ?: [];
        rsort($dumps); // নামেই তারিখ
        $keep = array_map('basename', array_slice($dumps, 0, self::KEEP_LAST));
        foreach (['uploads', 'private'] as $kind) { // ব্যাকআপ অনেকদিন ব্যর্থ হলেও শেষ ভালো জিপটা থাকে
            $zips = array_filter(glob($dir.'/'.$kind.'-*.zip') ?: [], fn ($f) => ! str_ends_with($f, '.enc.zip'));
            rsort($zips);
            $zips && $keep[] = basename($zips[0]);
        }
        foreach (File::files($dir) as $f) {
            $half = in_array($f->getExtension(), ['part', 'tmp'], true) && $f->getMTime() < now()->subHours(6)->getTimestamp(); // থেমে যাওয়া কাজের টুকরো
            if ($half || ($f->getMTime() < $cutoff && ! in_array($f->getFilename(), $keep, true))) {
                File::delete($f->getPathname());
            }
        }
    }
}
