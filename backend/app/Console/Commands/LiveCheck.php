<?php

namespace App\Console\Commands;

use App\Models\DeliveryZone;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * লাইভে যাওয়ার আগে/পরে সার্ভার আর সেটিংস যাচাই: `php artisan app:live-check`
 * FAIL থাকলে সাইট ঠিকমতো চলবে না; WARN মানে কোনো ফিচার বন্ধ বা অসম্পূর্ণ।
 */
class LiveCheck extends Command
{
    protected $signature = 'app:live-check';
    protected $description = 'Check server, configuration and integrations before/after going live';

    public const EXTENSIONS = ['ctype', 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'tokenizer', 'xml', 'zip'];

    /** @var array<int, array{string, string, string}> */
    private array $rows = [];

    private function add(string $status, string $check, string $note = ''): void
    {
        $this->rows[] = [$status, $check, $note];
    }

    private function ok(bool $cond, string $check, string $failNote, string $level = 'FAIL', string $okNote = ''): void
    {
        $this->add($cond ? 'OK' : $level, $check, $cond ? $okNote : $failNote);
    }

    public function handle(SettingsRepository $s): int
    {
        // সার্ভার
        $this->ok(version_compare(PHP_VERSION, '8.2.0', '>='), 'PHP version', 'PHP 8.2+ is required (cPanel → MultiPHP Manager)', okNote: PHP_VERSION);
        $missing = array_values(array_filter(self::EXTENSIONS, fn ($e) => ! extension_loaded($e)));
        $this->ok($missing === [], 'PHP extensions', 'Missing: '.implode(', ', $missing).' (cPanel → Select PHP Version → Extensions)');
        $this->ok(function_exists('imagewebp'), 'GD WebP', 'No WebP — images stay in their original format', 'WARN');
        $this->ok(is_writable(storage_path()) && is_writable(base_path('bootstrap/cache')), 'Writable folders', 'storage/ and bootstrap/cache must be writable (755)');

        // কনফিগ
        $prod = app()->isProduction();
        $this->ok($prod, 'APP_ENV', 'Set APP_ENV=production on the live site', 'WARN', config('app.env'));
        $this->ok(! config('app.debug') || ! $prod, 'APP_DEBUG', 'Set APP_DEBUG=false on the live site — otherwise error pages show secrets');
        $this->ok(filled(config('app.key')), 'APP_KEY', 'Run php artisan key:generate');
        $this->ok(str_starts_with((string) config('app.url'), 'https://') || ! $prod, 'APP_URL https', 'APP_URL must start with https://', okNote: (string) config('app.url'));
        $this->ok((bool) config('session.secure') || ! $prod, 'Secure session cookie', 'Set SESSION_SECURE_COOKIE=true', 'WARN');
        $this->ok(config('queue.default') === 'database', 'Queue driver', 'Set QUEUE_CONNECTION=database (shared hosting)');

        // ডাটাবেজ
        try {
            DB::connection()->getPdo();
            $this->add('OK', 'Database connection', DB::connection()->getDatabaseName());
            $files = collect(File::files(database_path('migrations')))->map(fn ($f) => $f->getFilenameWithoutExtension());
            $pending = $files->diff(app('migrator')->getRepository()->getRan());
            $this->ok($pending->isEmpty(), 'Migrations', 'Pending: '.$pending->count().' — php artisan migrate --force');
            $this->ok(User::role(User::ROLE_SUPER_ADMIN)->exists(), 'Super admin user', 'Run php artisan db:seed --force with ADMIN_EMAIL/ADMIN_PASSWORD');
            $zones = DeliveryZone::active()->where('charge', '>', 0)->count();
            $this->ok($zones > 0, 'Delivery zones', 'Set charges in Admin → Delivery zones and turn them on (checkout needs it)', okNote: $zones.' active');
        } catch (Throwable $e) {
            $this->add('FAIL', 'Database connection', mb_substr($e->getMessage(), 0, 120));
        }

        // ফাইল
        $this->ok(is_file(public_path('app/index.html')), 'Storefront build', 'Run npm run build in frontend and upload public/app');
        $this->ok(file_exists(public_path('storage')), 'Storage link', 'php artisan storage:link (or see deploy.md)');

        // cron
        $beat = Cache::get('scheduler.heartbeat');
        $this->ok($beat && now()->timestamp - (int) $beat < 300, 'Cron / scheduler', 'schedule:run has not run in the last 5 minutes — check cPanel Cron Jobs', okNote: $beat ? 'last '.now()->diffForHumans(now()->setTimestamp((int) $beat), true).' ago' : '');
        // কাজের সারি (SMS, কুরিয়ার, বিকাশ): cron চললেও সারি আটকে থাকতে পারে
        try {
            $oldest = DB::table('jobs')->where('available_at', '<=', now()->timestamp)->min('available_at');
            $wait = $oldest ? intdiv(now()->timestamp - (int) $oldest, 60) : 0;
            $this->ok($wait < 20, 'Job queue', "The oldest job has waited {$wait} minutes: SMS and courier work is stuck. Run php artisan schedule:clear-cache, then check cron", okNote: $wait ? "oldest waits {$wait} min" : 'empty');
            $failed = DB::table('failed_jobs')->where('failed_at', '>', now()->subDay())->count();
            $this->ok($failed === 0, 'Failed jobs (24 hours)', $failed.' failed. See php artisan queue:failed', 'WARN');
        } catch (Throwable $e) {
            $this->add('WARN', 'Job queue', mb_substr($e->getMessage(), 0, 120));
        }
        try {
            $dump = Process::timeout(10)->run([config('backup.mysqldump'), '--version']);
            $this->ok($dump->successful(), 'mysqldump (backup)', 'Not found — set BACKUP_MYSQLDUMP_PATH', 'WARN');
        } catch (Throwable) {
            $this->add('WARN', 'mysqldump (backup)', 'Not found — set BACKUP_MYSQLDUMP_PATH');
        }
        $this->ok(filled(config('backup.mail_to')), 'Off-server backup', 'No BACKUP_MAIL_TO — download backups from cPanel regularly', 'WARN');
        $this->ok(config('mail.default') !== 'log' || ! $prod, 'Mail (SMTP)', 'Set MAIL_MAILER=smtp (password reset emails)', 'WARN');

        // ইন্টিগ্রেশন (অ্যাডমিন → Settings → Payment & messaging)
        if ($s->get('payment.bkash.enabled')) {
            $this->ok($s->get('payment.bkash.mode') === 'live', 'bKash mode', 'bKash is still in sandbox — no real payments', 'WARN', 'live');
        } else {
            $this->add('WARN', 'bKash', 'Off — only COD works');
        }
        $this->ok(filled($s->get('sms.primary')), 'SMS gateway', 'Not set — OTP and order SMS are only written to the log', 'WARN');
        $this->ok((bool) $s->get('whatsapp.enabled'), 'WhatsApp', 'Off — messages go by SMS only', 'WARN');
        $this->ok(filled($s->get('courier.pathao.client_id')) || filled($s->get('courier.steadfast.api_key')), 'Courier API', 'No Pathao/Steadfast key — manual courier only', 'WARN');
        $this->ok($s->get('courier.pathao.mode') !== 'sandbox' || blank($s->get('courier.pathao.client_id')), 'Pathao mode', 'Pathao is still in sandbox', 'WARN');
        $this->ok(filled($s->get('marketing.pixel_id')), 'Facebook Pixel', 'Not set', 'WARN');

        $this->table(['Status', 'Check', 'Note'], array_map(fn ($r) => [match ($r[0]) {
            'OK' => '<fg=green>OK</>', 'WARN' => '<fg=yellow>WARN</>', default => '<fg=red>FAIL</>',
        }, $r[1], $r[2]], $this->rows));

        $fails = count(array_filter($this->rows, fn ($r) => $r[0] === 'FAIL'));
        $warns = count(array_filter($this->rows, fn ($r) => $r[0] === 'WARN'));
        $fails ? $this->error("{$fails} FAIL, {$warns} WARN") : $this->info("All required checks passed ({$warns} warnings).");

        return $fails ? self::FAILURE : self::SUCCESS;
    }
}
