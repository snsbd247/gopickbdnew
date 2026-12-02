<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * ভেন্ডর প্যানেল /vendor (ফেজ ১৫) — নিজের প্রোডাক্ট, অর্ডার, আয়, ওয়ালেট আর টাকা তোলা।
 * Multi-vendor মডিউল বন্ধ থাকলে কেউ ঢুকতে পারে না (User::canAccessPanel), রেজিস্ট্রেশনও বন্ধ।
 */
class VendorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('vendor')
            ->path('vendor')
            ->login()
            ->registration(\App\Filament\Vendor\Pages\Register::class)
            ->passwordReset()
            ->brandName(fn () => \App\Support\Brand::name().' · Seller')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('3.6rem')
            ->favicon(fn () => \App\Support\Brand::favicon())
            ->font('Inter')
            ->darkMode(false)
            ->maxContentWidth(\Filament\Support\Enums\MaxWidth::Full)
            ->colors([
                'primary' => Color::hex('#8F2252'),
                'danger' => Color::Rose,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'info' => Color::Sky,
                'gray' => Color::Stone,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->discoverResources(in: app_path('Filament/Vendor/Resources'), for: 'App\\Filament\\Vendor\\Resources')
            ->discoverPages(in: app_path('Filament/Vendor/Pages'), for: 'App\\Filament\\Vendor\\Pages')
            ->pages([\App\Filament\Vendor\Pages\Dashboard::class])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
