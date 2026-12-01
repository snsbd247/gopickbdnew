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
        $this->ok(version_compare(PHP_VERSION, '8.2.0', '>='), 'PHP version', 'PHP 8.2+ লাগবে (cPanel → MultiPHP Manager)', okNote: PHP_VERSION);
        $missing = array_values(array_filter(self::EXTENSIONS, fn ($e) => ! extension_loaded($e)));
        $this->ok($missing === [], 'PHP extensions', 'নেই: '.implode(', ', $missing).' (cPanel → Select PHP Version → Extensions)');
        $this->ok(function_exists('imagewebp'), 'GD WebP', 'WebP নেই — ছবি আসল ফরম্যাটেই থাকবে', 'WARN');
        $this->ok(is_writable(storage_path()) && is_writable(base_path('bootstrap/cache')), 'Writable folders', 'storage/ আর bootstrap/cache লেখার অনুমতি লাগবে (755)');

        // কনফিগ
        $prod = app()->isProduction();
        $this->ok($prod, 'APP_ENV', 'লাইভে APP_ENV=production দিন', 'WARN', config('app.env'));
        $this->ok(! config('app.debug') || ! $prod, 'APP_DEBUG', 'লাইভে APP_DEBUG=false — না হলে এরর পেজে গোপন তথ্য দেখা যায়');
        $this->ok(filled(config('app.key')), 'APP_KEY', 'php artisan key:generate চালান');
        $this->ok(str_starts_with((string) config('app.url'), 'https://') || ! $prod, 'APP_URL https', 'APP_URL https:// দিয়ে শুরু হতে হবে', okNote: (string) config('app.url'));
        $this->ok((bool) config('session.secure') || ! $prod, 'Secure session cookie', 'SESSION_SECURE_COOKIE=true দিন', 'WARN');
        $this->ok(config('queue.default') === 'database', 'Queue driver', 'QUEUE_CONNECTION=database দিন (শেয়ার্ড হোস্টিং)');

        // ডাটাবেজ
        try {
            DB::connection()->getPdo();
            $this->add('OK', 'Database connection', DB::connection()->getDatabaseName());
            $files = collect(File::files(database_path('migrations')))->map(fn ($f) => $f->getFilenameWithoutExtension());
            $pending = $files->diff(app('migrator')->getRepository()->getRan());
            $this->ok($pending->isEmpty(), 'Migrations', 'বাকি: '.$pending->count().' — php artisan migrate --force');
            $this->ok(User::role(User::ROLE_SUPER_ADMIN)->exists(), 'Super admin user', 'ADMIN_EMAIL/ADMIN_PASSWORD দিয়ে php artisan db:seed --force');
            $zones = DeliveryZone::active()->where('charge', '>', 0)->count();
            $this->ok($zones > 0, 'Delivery zones', 'অ্যাডমিন → Delivery zones-এ চার্জ দিয়ে চালু করুন (না হলে চেকআউট হবে না)', okNote: $zones.' active');
        } catch (Throwable $e) {
            $this->add('FAIL', 'Database connection', mb_substr($e->getMessage(), 0, 120));
        }

        // ফাইল
        $this->ok(is_file(public_path('app/index.html')), 'Storefront build', 'frontend-এ npm run build করে public/app আপলোড করুন');
        $this->ok(file_exists(public_path('storage')), 'Storage link', 'php artisan storage:link (অথবা deploy.md দেখুন)');

        // cron
        $beat = Cache::get('scheduler.heartbeat');
        $this->ok($beat && now()->timestamp - (int) $beat < 300, 'Cron / scheduler', 'গত ৫ মিনিটে schedule:run চলেনি — cPanel Cron Jobs দেখুন', okNote: $beat ? 'last '.now()->diffForHumans(now()->setTimestamp((int) $beat), true).' ago' : '');
        try {
            $dump = Process::timeout(10)->run([config('backup.mysqldump'), '--version']);
            $this->ok($dump->successful(), 'mysqldump (backup)', 'পাওয়া যায়নি — BACKUP_MYSQLDUMP_PATH দিন', 'WARN');
        } catch (Throwable) {
            $this->add('WARN', 'mysqldump (backup)', 'পাওয়া যায়নি — BACKUP_MYSQLDUMP_PATH দিন');
        }
        $this->ok(filled(config('backup.mail_to')), 'Off-server backup', 'BACKUP_MAIL_TO নেই — নিয়মিত cPanel থেকে ব্যাকআপ ডাউনলোড করুন', 'WARN');
        $this->ok(config('mail.default') !== 'log' || ! $prod, 'Mail (SMTP)', 'MAIL_MAILER=smtp সেট করুন (পাসওয়ার্ড রিসেট ইমেইল)', 'WARN');

        // ইন্টিগ্রেশন (অ্যাডমিন → Settings → Payment & messaging)
        if ($s->get('payment.bkash.enabled')) {
            $this->ok($s->get('payment.bkash.mode') === 'live', 'bKash mode', 'bKash এখনো sandbox-এ — আসল টাকা নেবে না', 'WARN', 'live');
        } else {
            $this->add('WARN', 'bKash', 'বন্ধ — শুধু COD চলবে');
        }
        $this->ok(filled($s->get('sms.primary')), 'SMS gateway', 'সেট নেই — OTP আর অর্ডার SMS শুধু লগে লেখা হবে', 'WARN');
        $this->ok((bool) $s->get('whatsapp.enabled'), 'WhatsApp', 'বন্ধ — মেসেজ শুধু SMS-এ যাবে', 'WARN');
        $this->ok(filled($s->get('courier.pathao.client_id')) || filled($s->get('courier.steadfast.api_key')), 'Courier API', 'Pathao/Steadfast key নেই — শুধু manual কুরিয়ার', 'WARN');
        $this->ok($s->get('courier.pathao.mode') !== 'sandbox' || blank($s->get('courier.pathao.client_id')), 'Pathao mode', 'Pathao এখনো sandbox-এ', 'WARN');
        $this->ok(filled($s->get('marketing.pixel_id')), 'Facebook Pixel', 'সেট নেই', 'WARN');

        $this->table(['Status', 'Check', 'Note'], array_map(fn ($r) => [match ($r[0]) {
            'OK' => '<fg=green>OK</>', 'WARN' => '<fg=yellow>WARN</>', default => '<fg=red>FAIL</>',
        }, $r[1], $r[2]], $this->rows));

        $fails = count(array_filter($this->rows, fn ($r) => $r[0] === 'FAIL'));
        $warns = count(array_filter($this->rows, fn ($r) => $r[0] === 'WARN'));
        $fails ? $this->error("{$fails} FAIL, {$warns} WARN") : $this->info("All required checks passed ({$warns} warnings).");

        return $fails ? self::FAILURE : self::SUCCESS;
    }
}
