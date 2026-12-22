<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\DeliveryZoneSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * নতুন ক্লায়েন্টের ইনস্টলার (ফেজ ৯ — White-label)। .env (DB, APP_KEY, APP_URL) বসানোর পর:
 *   php artisan app:install
 * ধাপ: সার্ভার যাচাই → ডাটাবেস → দোকানের তথ্য → প্রথম অ্যাডমিন → Platform owner → মডিউল → ডেমো ডাটা (ঐচ্ছিক)।
 * প্রশ্নগুলো option দিয়েও দেয়া যায় (স্ক্রিপ্ট/টেস্টের জন্য, --no-interaction সহ)।
 */
class AppInstall extends Command
{
    protected $signature = 'app:install
        {--shop= : Shop name}
        {--phone= : Shop phone}
        {--whatsapp= : WhatsApp number with country code}
        {--email= : Shop email}
        {--address= : Shop address}
        {--locale= : Default language (en or bn)}
        {--admin-name= : First admin name}
        {--admin-email= : First admin email}
        {--admin-password= : First admin password (min 8)}
        {--owner-email= : Platform owner email (you)}
        {--developer-email= : Developer email (modules, subscription; default = platform owner)}
        {--mode= : Business type: online, pos, online_pos, marketplace, all (sets Online store / POS / Multi-vendor / Landing pages)}
        {--modules= : Comma separated module keys to switch on (default: all built modules)}
        {--demo : Add demo products}
        {--force : Run even if already installed}';

    protected $description = 'Install the shop for a new client (checks, database, shop info, admin, modules)';

    public const INSTALLED = 'platform.installed_at';

    public function handle(SettingsRepository $settings): int
    {
        $this->info('Shop installer — version '.config('app.version'));

        // ১. সার্ভার যাচাই
        $problems = $this->checks();
        foreach ($problems as $p) {
            $this->error('✗ '.$p);
        }
        if ($problems) {
            return self::FAILURE;
        }
        $this->line('✓ Server checks passed');

        if ($settings->get(self::INSTALLED) && ! $this->option('force')) {
            $this->error('Already installed on '.$settings->get(self::INSTALLED).'. Use php artisan app:update for new versions (or --force to run again).');

            return self::FAILURE;
        }

        // ২. ডাটাবেস
        Artisan::call('migrate', ['--force' => true]);
        foreach ([RolesSeeder::class, SettingsSeeder::class, DeliveryZoneSeeder::class, MessageTemplateSeeder::class] as $seeder) {
            Artisan::call('db:seed', ['--class' => $seeder, '--force' => true]);
        }
        $settings->flush();
        app(\App\Services\Accounting\ChartOfAccounts::class)->ensure();
        $this->line('✓ Database ready');

        // ৩. দোকানের তথ্য
        $shop = $this->ask_('shop', fn () => text('Shop name', required: true));
        $phone = $this->ask_('phone', fn () => text('Shop phone', placeholder: '01XXXXXXXXX', required: true));
        $whatsapp = $this->ask_('whatsapp', fn () => text('WhatsApp number with country code (optional)', placeholder: '8801XXXXXXXXX'));
        $email = $this->ask_('email', fn () => text('Shop email (optional)'));
        $address = $this->ask_('address', fn () => text('Shop address (optional)'));
        $locale = $this->ask_('locale', fn () => select('Default website language', ['en' => 'English', 'bn' => 'বাংলা'], 'en'));
        if (! in_array($locale, ['en', 'bn'], true)) {
            $locale = 'en';
        }
        $settings->setMany(array_filter([
            'general.site_name' => $shop, 'general.phone' => $phone, 'general.whatsapp_number' => $whatsapp,
            'general.email' => $email, 'general.address_en' => $address, 'general.default_locale' => $locale,
        ], fn ($v) => $v !== null && $v !== ''));
        $this->line('✓ Shop details saved');

        // ৪. প্রথম অ্যাডমিন (ক্লায়েন্টের Super Admin)
        $adminEmail = Str::lower((string) $this->ask_('admin-email', fn () => text('Admin email (client login)', required: true, validate: fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Enter a valid email')));
        $adminPass = (string) $this->ask_('admin-password', fn () => password('Admin password (min 8)', required: true, validate: fn ($v) => strlen($v) >= 8 ? null : 'At least 8 characters'));
        if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPass) < 8) {
            $this->error('Admin email must be valid and the password at least 8 characters.');

            return self::FAILURE;
        }
        $admin = User::updateOrCreate(['email' => $adminEmail], [
            'name' => $this->ask_('admin-name', fn () => text('Admin name', default: 'Admin')) ?: 'Admin',
            'password' => $adminPass, 'type' => User::TYPE_ADMIN, 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $admin->syncRoles([User::ROLE_SUPER_ADMIN]);
        $this->line("✓ Admin {$adminEmail}");

        // ৫. Platform owner (আপনি)
        $owner = Str::lower((string) $this->ask_('owner-email', fn () => text('Platform owner email (you — controls modules)', default: $adminEmail)));
        if ($owner) {
            Artisan::call('app:platform-owner', ['email' => $owner, '--create' => true]);
            $this->line(trim(Artisan::output()));
        }
        // ৫ক. Developer (v1.38.0) — মডিউল আর সাবস্ক্রিপশন; না দিলে Platform owner-ই
        $dev = Str::lower((string) ($this->option('developer-email') ?: $owner));
        if ($dev) {
            Artisan::call('app:developer', ['email' => $dev, '--create' => true]);
            $this->line(trim(Artisan::output()));
        }

        // ৬. মডিউল
        $built = array_keys(array_filter(Modules::ALL, fn ($m) => $m[3] === null));
        $chosen = $this->option('modules') !== null
            ? array_values(array_intersect($built, array_map('trim', explode(',', (string) $this->option('modules')))))
            : ($this->input->isInteractive()
                ? multiselect('Modules to switch on', collect($built)->mapWithKeys(fn ($k) => [$k => Modules::ALL[$k][0]])->all(), default: $built)
                : $built);
        $states = collect($built)->mapWithKeys(fn ($k) => [$k => in_array($k, $chosen, true)])->all();

        // ব্যবসার ধরন (plan.md §১৪.গ): Online store / POS / Multi-vendor / Landing pages একসাথে বসে
        $mode = $this->option('mode') ?? ($this->input->isInteractive() && $this->option('modules') === null
            ? select('Business type', collect(Modules::MODES)->map(fn ($m) => $m[0])->all(), default: 'online')
            : null);
        if ($mode !== null) {
            if (! isset(Modules::MODES[$mode])) {
                $this->error('Unknown --mode. Use one of: '.implode(', ', array_keys(Modules::MODES)));

                return self::FAILURE;
            }
            $states = Modules::modeStates($mode) + $states;
        } elseif (! $states['storefront'] && ! $states['pos']) {
            $states['storefront'] = true; // বিক্রির অন্তত একটা পথ — ধরন না বললে অনলাইন স্টোর
        }
        // যে মডিউলের নির্ভরতা বন্ধ (যেমন POS-only ধরনে Own delivery riders — অনলাইন স্টোর লাগে) সেটাও বন্ধ
        for ($pass = 0; $pass < 3; $pass++) { // শিকল: offline_sync → branches → inventory
            foreach (Modules::NEEDS as $key => [$needs]) {
                if (! empty($states[$key]) && ! collect($needs)->contains(fn ($n) => ! empty($states[$n]))) {
                    $states[$key] = false;
                }
            }
        }
        if ($error = Modules::validate($states)) {
            $this->error($error);

            return self::FAILURE;
        }
        Modules::save($states);
        $this->line('✓ Business type: '.(Modules::MODES[Modules::currentMode()][0] ?? 'Custom'));
        $this->line('✓ Modules: '.(implode(', ', array_keys(array_filter(Modules::states()))) ?: 'none'));

        // ৭. ডেমো ডাটা (ঐচ্ছিক)
        $demo = $this->option('demo') || ($this->input->isInteractive() && confirm('Add demo products?', default: false));
        if ($demo) {
            Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class, '--force' => true]);
            $this->line('✓ Demo products added');
        }

        if (! is_link(public_path('storage')) && ! is_dir(public_path('storage'))) {
            rescue(fn () => Artisan::call('storage:link'), report: false);
        }

        $settings->setMany([self::INSTALLED => now()->toDateTimeString(), 'platform.installed_version' => config('app.version')]);
        $this->newLine();
        $this->info("Installed. Log in at ".url('/admin')." — then add the logo, colours and delivery charges in Settings.");

        return self::SUCCESS;
    }

    /** option থাকলে সেটা, নইলে প্রশ্ন (non-interactive হলে খালি) */
    private function ask_(string $option, callable $prompt): ?string
    {
        $v = $this->option($option);
        if ($v !== null) {
            return (string) $v;
        }

        return $this->input->isInteractive() ? (string) $prompt() : null;
    }

    /** @return string[] সমস্যার তালিকা */
    private function checks(): array
    {
        $p = [];
        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            $p[] = 'PHP 8.2 or newer is needed (found '.PHP_VERSION.')';
        }
        foreach (['pdo_mysql', 'mbstring', 'openssl', 'intl', 'fileinfo', 'gd', 'curl', 'zip'] as $ext) {
            if (! extension_loaded($ext)) {
                $p[] = "PHP extension missing: {$ext}";
            }
        }
        if (! config('app.key')) {
            $p[] = 'APP_KEY is empty — run php artisan key:generate';
        }
        foreach ([storage_path(), base_path('bootstrap/cache')] as $dir) {
            if (! is_writable($dir)) {
                $p[] = "Not writable: {$dir}";
            }
        }
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $p[] = 'Cannot connect to the database — check DB_* in .env ('.Str::limit($e->getMessage(), 120).')';
        }

        return $p;
    }
}
