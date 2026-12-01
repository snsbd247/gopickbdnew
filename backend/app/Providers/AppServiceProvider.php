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
    }

    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->ip()));
        RateLimiter::for('newsletter', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));
        // অর্ডার: প্রতি IP মিনিটে ৫টা, ঘণ্টায় ২০টা (ফেক অর্ডার ঠেকাতে)
        RateLimiter::for('checkout', fn (Request $r) => [
            Limit::perMinute(5)->by('co-m:'.$r->ip()),
            Limit::perHour(20)->by('co-h:'.$r->ip()),
        ]);
        RateLimiter::for('quote', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('visit', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('incomplete', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
    }
}
