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
        // SMS: অ্যাডমিন সেটিংসে BulkSMSBD/GreenWeb দিলে আসল SMS, না দিলে শুধু লগ
        $this->app->bind(\App\Services\Sms\SmsSender::class, \App\Services\Sms\SmsManager::class);
    }

    public function boot(): void
    {
        // হিসাবের অটো-এন্ট্রি (ফেজ ১০)
        foreach ([\App\Models\Order::class, \App\Models\Payment::class, \App\Models\Shipment::class, \App\Models\Purchase::class,
            \App\Models\SupplierPayment::class, \App\Models\Expense::class] as $model) {
            $model::observe(\App\Observers\AccountingObserver::class);
        }
        // স্টক লেজার (ফেজ ১১): ফর্ম/CSV থেকে সরাসরি স্টক বদল
        \App\Models\Product::observe(\App\Observers\StockObserver::class);
        \App\Models\ProductVariant::observe(\App\Observers\StockObserver::class);
        \App\Models\StockMovement::observe(\App\Observers\AccountingObserver::class);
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

        // অ্যাডমিন থিম (UI.md §৩.ক) — `php artisan filament:assets` দিয়ে public/css-এ যায়
        \Filament\Support\Facades\FilamentAsset::register([
            \Filament\Support\Assets\Css::make('shop-admin', resource_path('css/admin-theme.css')),
        ]);

        // অ্যাডমিনে আপলোড করা JPG/PNG → WebP (১৬০০px পর্যন্ত); অন্য ফাইল আগের মতো
        \Filament\Forms\Components\FileUpload::configureUsing(fn (\Filament\Forms\Components\FileUpload $upload) => $upload
            ->saveUploadedFileUsing(function (\Filament\Forms\Components\FileUpload $component, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file): ?string {
                if (! $file->exists()) {
                    return null;
                }
                $webp = app(\App\Services\Media\ImageOptimizer::class)->storeAsWebp(
                    $file->get(), (string) $file->getMimeType(), $component->getDiskName(), $component->getDirectory(), $component->getVisibility(),
                );
                if ($webp) {
                    return $webp;
                }
                $method = $component->getVisibility() === 'public' ? 'storePubliclyAs' : 'storeAs';

                return $file->{$method}($component->getDirectory(), $component->getUploadedFileNameForStorage($file), $component->getDiskName());
            }));
    }
}
