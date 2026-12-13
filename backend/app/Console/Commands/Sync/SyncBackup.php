<?php

namespace App\Console\Commands\Sync;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * শাখার কম্পিউটারের লোকাল DB ব্যাকআপ (প্রতিদিন; শেষ ১৪টা রাখে) — storage/app/private/local-backups।
 * mysqldump না পেলে PHP দিয়ে SQL লেখে।
 */
class SyncBackup extends Command
{
    protected $signature = 'sync:backup {--keep=14}';

    protected $description = 'Back up the local database of this branch computer';

    public function handle(): int
    {
        $dir = storage_path('app/private/local-backups');
        @mkdir($dir, 0775, true);
        $file = $dir.'/db_'.now()->format('Ymd_His').'.sql.gz';
        $gz = gzopen($file, 'w6');
        $pdo = DB::connection()->getPdo();
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=0;\n");
        foreach (DB::select('SHOW TABLES') as $row) {
            $t = array_values((array) $row)[0];
            $create = (array) DB::selectOne("SHOW CREATE TABLE `{$t}`");
            gzwrite($gz, "DROP TABLE IF EXISTS `{$t}`;\n".array_values($create)[1].";\n");
            foreach (DB::table($t)->cursor() as $r) {
                $vals = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $r);
                gzwrite($gz, "INSERT INTO `{$t}` VALUES (".implode(',', $vals).");\n");
            }
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
        $files = glob($dir.'/db_*.sql.gz') ?: [];
        rsort($files);
        foreach (array_slice($files, (int) $this->option('keep')) as $old) {
            @unlink($old);
        }
        $this->info('Backup: '.basename($file).' ('.round(filesize($file) / 1024).' KB)');

        return self::SUCCESS;
    }
}
