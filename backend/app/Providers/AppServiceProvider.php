<?php

namespace App\Providers;

use App\Services\Settings\SettingsRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsRepository::class);
        // অফার (মডিউল offers): এক রিকোয়েস্ট/জবে চলা অফার একবার পড়া; অফার বদলালে খালি হয় (Offer::booted)
        $this->app->scoped(\App\Services\Marketing\Offers::class);
        $this->app->scoped(\App\Services\Hrm\Roster::class);
        $this->app->scoped(\App\Services\Security\TwoFactor::class); // এক রিকোয়েস্টে একবার পড়া
        // SMS: অ্যাডমিন সেটিংসে BulkSMSBD/GreenWeb দিলে আসল SMS, না দিলে শুধু লগ
        $this->app->bind(\App\Services\Sms\SmsSender::class, \App\Services\Sms\SmsManager::class);

        // অফলাইন সিংক (plan.md §১৪.ছ): সব Eloquent লেখা SyncBuilder দিয়ে (সিংক বন্ধ থাকলে সরাসরি চলে যায়)
        \Closure::bind(static fn () => \Illuminate\Database\Eloquent\Model::$builder = \App\Sync\SyncBuilder::class, null, \Illuminate\Database\Eloquent\Model::class)();
        // সিংক চালু নোডে ID-র ভাগ: প্রতিটা DB কানেকশনের শুরুতে
        if ($sql = \App\Sync\Node::initSql()) {
            $attr = PHP_VERSION_ID >= 80500 ? \Pdo\Mysql::ATTR_INIT_COMMAND : \PDO::MYSQL_ATTR_INIT_COMMAND;
            foreach (['mysql', 'mariadb'] as $c) {
                config(["database.connections.$c.options" => (config("database.connections.$c.options") ?? []) + [$attr => $sql]]);
            }
        }
    }

    public function boot(): void
    {
        // English only (v1.39.0): a name saved only in Bangla (old data) still shows instead of a blank
        \Spatie\Translatable\Facades\Translatable::fallback(fallbackLocale: 'en', fallbackAny: true);

        // শাখার কম্পিউটারে বাইরের সার্ভিস (কুরিয়ার, SMS, বিকাশ, ফ্রড চেক) নয় — শুধু মূল সাইটের সাথে সিংক
        if (\App\Sync\Node::isLocal()) {
            if (! $this->app->runningInConsole()) {
                \App\Sync\LocalWeb::apply(request());
            }
            \Illuminate\Support\Facades\Http::globalRequestMiddleware(function ($request) {
                if ($request->getUri()->getHost() !== parse_url((string) \App\Sync\Node::get('cloud_url'), PHP_URL_HOST)) {
                    throw new \RuntimeException('Couriers, SMS, bKash and fraud checks run on the main site only, not on the branch computer.');
                }

                return $request;
            });
        }

        // Shareholder (শুধু দেখা) — plan.md §১৪.ঙ-খ
        $readOnly = \App\Support\ReadOnlyAccess::class;
        \Illuminate\Support\Facades\Gate::before(fn ($user, string $ability) => $user instanceof \App\Models\User && $readOnly::isReadOnly($user)
            && ! in_array($ability, $readOnly::VIEW_ABILITIES, true) ? false : null);
        // রোলের পার্মিশন (Staff & Roles → Roles): রিসোর্সের দেখা/যোগ/বদল/মুছা — Super Admin বাদে সব অ্যাডমিন
        \Illuminate\Support\Facades\Gate::before(function ($user, string $ability, array $args = []) {
            if (! $user instanceof \App\Models\User || ! $user->isAdmin()) {
                return null;
            }
            $what = \App\Support\Permissions::abilityFor($ability);
            $model = $args[0] ?? null;
            $model = is_object($model) ? $model::class : $model;
            $key = $what && is_string($model) ? \App\Support\Permissions::keyForModel($model) : null;
            // বন্ধ মডিউলের রিসোর্স কারো জন্য নয় — Super Admin-ও না (মেনুতেও লুকায়; মালিক 2026-12-24)
            if ($key && ($module = \App\Support\Permissions::moduleOf($key)) && ! \App\Support\Modules::enabled($module)) {
                return false;
            }
            if ($user->isSuperAdmin()) {
                return null;
            }

            return $key && ! \App\Support\Permissions::allows($user, $key, $what) ? false : null;
        });
        foreach ([\Filament\Actions\Action::class, \Filament\Tables\Actions\Action::class, \Filament\Tables\Actions\BulkAction::class] as $actionClass) {
            $actionClass::configureUsing(function ($action) use ($readOnly) {
                if ($readOnly::active() && ! $readOnly::safeAction($action->getName())) {
                    $action->authorize(fn () => false);

                    return;
                }
                // রিসোর্সের নিজস্ব বাটন (Confirm, Send to courier, Receive ...) = সেই মেন্যুর "Edit" পার্মিশন।
                // Filament-এর নিজের বাটন ক্লাস (EditAction, DeleteAction...) Filament নিজেই Gate দিয়ে দেখে — সেগুলো ছোঁয়া হয় না।
                // শুধু নাম 'delete'/'edit'/'cancel' দিলে ছাড় নেই (v1.39.7); পেজের Save/Cancel ফর্ম-বাটন চালানোর সময় চেনা যায়।
                if (! \App\Support\Permissions::isBuiltInAction($action)) {
                    $action->authorize(fn ($livewire = null) => \App\Support\Permissions::isStandardAction($action)
                        || \App\Support\Permissions::actionAllowed($action->getName(), $livewire));
                }
            });
        }
        \Illuminate\Support\Facades\Event::listen(['eloquent.saving: *', 'eloquent.deleting: *'],
            fn (string $event, array $models) => isset($models[0]) && $models[0] instanceof \Illuminate\Database\Eloquent\Model ? $readOnly::guard($models[0]) : null);

        // নিরাপত্তা লগ: লগইন সফল/ব্যর্থ/লক — storage/logs/security-*.log (পাসওয়ার্ড কখনো লেখা হয় না)
        $sec = fn (string $what, array $ctx = []) => \Illuminate\Support\Facades\Log::channel('security')->info($what, $ctx + [
            'ip' => request()->ip(), 'path' => request()->path(), 'ua' => mb_substr((string) request()->userAgent(), 0, 120),
        ]);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class,
            fn ($e) => $sec('login', ['user_id' => $e->user?->getAuthIdentifier(), 'type' => $e->user?->type ?? null]));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class,
            fn ($e) => $sec('login_failed', ['login' => mb_substr((string) ($e->credentials['email'] ?? $e->credentials['phone'] ?? $e->credentials['login'] ?? ''), 0, 120), 'user_id' => $e->user?->getAuthIdentifier()]));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Lockout::class, fn ($e) => $sec('lockout'));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\PasswordReset::class,
            fn ($e) => $sec('password_reset', ['user_id' => $e->user?->getAuthIdentifier()]));

        // কাজের হিসাব: কে কী বদলাল বা মুছল (plan.md §১৪.ঠ-১)
        \App\Services\Security\ActivityLogger::register();
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, fn ($e) => $e->user instanceof \App\Models\User && $e->user->type !== \App\Models\User::TYPE_CUSTOMER
            ? \App\Services\Security\ActivityLogger::write('login', 'Staff', $e->user, $e->user->name, by: $e->user) : null);

        // হিসাবের অটো-এন্ট্রি (ফেজ ১০)
        foreach ([\App\Models\Order::class, \App\Models\Payment::class, \App\Models\Shipment::class, \App\Models\Purchase::class,
            \App\Models\SupplierPayment::class, \App\Models\Expense::class, \App\Models\OrderPayment::class] as $model) {
            $model::observe(\App\Observers\AccountingObserver::class);
        }
        // স্টক লেজার (ফেজ ১১): ফর্ম/CSV থেকে সরাসরি স্টক বদল
        \App\Models\Product::observe(\App\Observers\StockObserver::class);
        \App\Models\ProductVariant::observe(\App\Observers\StockObserver::class);
        \App\Models\StockMovement::observe(\App\Observers\AccountingObserver::class);
        // IndexNow: পাবলিক পেজ বদলালে Bing ইত্যাদিকে জানানো (শুধু production)
        foreach ([\App\Models\Product::class, \App\Models\Category::class, \App\Models\Page::class] as $model) {
            $model::observe(\App\Observers\IndexNowObserver::class);
        }
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->ip()));
        RateLimiter::for('newsletter', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));
        // অর্ডার: প্রতি IP মিনিটে ৫টা, ঘণ্টায় ২০টা (ফেক অর্ডার ঠেকাতে)
        RateLimiter::for('checkout', fn (Request $r) => [
            Limit::perMinute(5)->by('co-m:'.$r->ip()),
            Limit::perHour(20)->by('co-h:'.$r->ip()),
        ]);
        RateLimiter::for('quote', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('visit', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('pageviews', fn (Request $r) => Limit::perMinute(60)->by('pv:'.$r->ip()));
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute(10)->by('auth:'.$r->ip()));
        RateLimiter::for('otp', fn (Request $r) => Limit::perMinute(3)->by('otp:'.$r->ip()));
        RateLimiter::for('track', fn (Request $r) => Limit::perMinute(10)->by('track:'.$r->ip()));
        // ইমেইলের রিসেট লিংক React-এর পেজে যাবে
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(
            fn ($user, string $token) => url('/reset-password?token='.$token.'&email='.urlencode($user->email))
        );
        RateLimiter::for('incomplete', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));

        // ল্যান্ডিং পেজের ভিডিও (৫০ MB) — Livewire-এর ডিফল্ট সীমা ১২ MB; প্রতিটা ফিল্ডের নিজের maxSize আলাদাভাবে আছে
        config([
            'livewire.temporary_file_upload.rules' => ['required', 'file', 'max:'.\App\Models\LandingPage::MAX_VIDEO_KB],
            'livewire.temporary_file_upload.max_upload_time' => 15,
        ]);

        // অ্যাডমিন থিম (UI.md §৩.ক) — `php artisan filament:assets` দিয়ে public/css-এ যায়
        \Filament\Support\Facades\FilamentAsset::register([
            \Filament\Support\Assets\Css::make('shop-admin', resource_path('css/admin-theme.css')),
        ]);
        // CSS বদলালে লিংকও বদলায় (?v=হ্যাশ), তাই ডেপ্লয়ের পরে ব্রাউজার পুরনো CSS রেখে দেয় না
        $css = public_path('css/app/shop-admin.css');
        \Filament\Support\Facades\FilamentAsset::appVersion(is_file($css) ? substr(md5_file($css), 0, 10) : (string) config('app.version'));

        // সব তালিকা (v1.38.0, মালিকের নির্দেশ): ডিফল্ট ৫০টা, বাছাই ৫০/১০০/২০০/৫০০ — বাকিগুলো পরের পাতায়।
        // কোনো টেবিলে আলাদা paginated() দিলে সেটাই চলে (যেমন ড্যাশবোর্ডের ছোট কার্ড)।
        \Filament\Tables\Table::configureUsing(fn (\Filament\Tables\Table $table) => $table
            ->paginated([50, 100, 200, 500])->defaultPaginationPageOption(50));

        // তালিকার সুইচ আর লেখার ঘর: শুধু দেখার অনুমতি থাকলে বন্ধ (Filament এগুলোতে পার্মিশন দেখে না)
        foreach ([\Filament\Tables\Columns\ToggleColumn::class, \Filament\Tables\Columns\TextInputColumn::class,
            \Filament\Tables\Columns\SelectColumn::class, \Filament\Tables\Columns\CheckboxColumn::class] as $columnClass) {
            $columnClass::configureUsing(fn ($column) => $column->disabled(fn ($record = null) => ! \App\Support\Permissions::canEditInline($record ? $record::class : null)));
        }

        // private ফাইলের ঘরে বানানো path চলে না। isImportant: Filament-এর নিজের setUp() এর পরে বসতে হয়, নইলে ওটাই জেতে
        \Filament\Forms\Components\FileUpload::configureUsing(\App\Support\PrivateUploads::guard(...), isImportant: true);

        // অ্যাডমিনে আপলোড করা JPG/PNG → WebP (১৬০০px পর্যন্ত); অন্য ফাইল আগের মতো (কোন ঘরে হবে: ImageOptimizer::wants)
        // নিরাপত্তা: SVG/HTML/স্ক্রিপ্ট কোনো আপলোড ফিল্ডে নেয়া হয় না (Filament-এর image() SVG আটকায় না → stored XSS)
        // isImportant: উপরেরটার মতোই Filament-এর setUp()-এর পরে বসে; আগে ছিল না বলে এই সেভ কখনো চলতই না (v1.53.0-এ ঠিক)
        \Filament\Forms\Components\FileUpload::configureUsing(function (\Filament\Forms\Components\FileUpload $upload): void {
            $plain = (fn () => $this->saveUploadedFileUsing)->call($upload); // Filament-এর নিজের সেভ
            $upload->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                if ($value instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile && \App\Support\UploadGuard::dangerous($value)) {
                    $fail('This file type is not allowed.');
                }
            })->saveUploadedFileUsing(function (\Filament\Forms\Components\FileUpload $component, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file) use ($plain): ?string {
                if (! $file->exists() || \App\Support\UploadGuard::dangerous($file)) {
                    return null;
                }

                return app(\App\Services\Media\ImageOptimizer::class)->storeUpload($component, $file) ?? $plain($component, $file);
            });
        }, isImportant: true);
    }
}
