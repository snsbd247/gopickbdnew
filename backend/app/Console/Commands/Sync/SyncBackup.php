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
        $tmp = $file.'.part';
        $gz = gzopen($tmp, 'w6');
        $size = 0;
        $put = function (string $s) use ($gz, &$size) {
            gzwrite($gz, $s);
            $size += strlen($s);
        };
        $pdo = DB::connection()->getPdo();
        $put("SET FOREIGN_KEY_CHECKS=0;\n");
        foreach (DB::select('SHOW TABLES') as $row) {
            $t = array_values((array) $row)[0];
            $create = (array) DB::selectOne("SHOW CREATE TABLE `{$t}`");
            $put("DROP TABLE IF EXISTS `{$t}`;\n".array_values($create)[1].";\n");
            foreach (DB::table($t)->cursor() as $r) {
                $vals = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $r);
                $put("INSERT INTO `{$t}` VALUES (".implode(',', $vals).");\n");
            }
        }
        $put("SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
        \App\Console\Commands\BackupRun::finishGz($tmp, $file, $size); // পুরোটা না হলে এখানেই থামে, আগের ব্যাকআপ মোছে না
        $files = glob($dir.'/db_*.sql.gz') ?: [];
        rsort($files);
        foreach (array_slice($files, (int) $this->option('keep')) as $old) {
            @unlink($old);
        }
        $this->info('Backup: '.basename($file).' ('.round(filesize($file) / 1024).' KB)');

        return self::SUCCESS;
    }
}
