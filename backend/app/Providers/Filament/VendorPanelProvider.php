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
            ->colors(fn () => [
                'primary' => Color::hex(\App\Services\Theme\ThemeColors::brand()),
                'danger' => Color::Rose,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'info' => Color::Sky,
                'gray' => Color::Stone,
            ])
            ->sidebarCollapsibleOnDesktop()
            // প্রোফাইল মেনু: উপরে কার্ড (ছবি, নাম, ইমেইল, রোল), তারপর লিংক, শেষে লাল Sign out
            ->renderHook(\Filament\View\PanelsRenderHook::USER_MENU_PROFILE_BEFORE, fn () => view('filament.hooks.user-menu-header'))
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_END, fn () => view('filament.hooks.print-powered'))
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_START, fn () => view('filament.hooks.subscription-banner'))
            ->renderHook(\Filament\View\PanelsRenderHook::HEAD_END, fn () => view('filament.hooks.theme-vars'))
            ->userMenuItems([
                'profile' => \Filament\Navigation\MenuItem::make()->label('My profile')->icon('heroicon-o-user-circle')
                    ->url(fn () => \App\Filament\Vendor\Pages\Account\MyProfile::getUrl()),
                'password' => \Filament\Navigation\MenuItem::make()->label('Change password')->icon('heroicon-o-key')
                    ->url(fn () => \App\Filament\Vendor\Pages\Account\ChangePassword::getUrl()),
                'website' => \Filament\Navigation\MenuItem::make()->label('Visit website')->icon('heroicon-o-globe-alt')
                    ->url(fn () => url('/'))->openUrlInNewTab()->visible(fn () => \App\Support\SalesChannels::online()),
                'logout' => \Filament\Navigation\MenuItem::make()->label('Sign out')->color('danger'),
            ])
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
                \App\Http\Middleware\PanelAuthenticate::class, // = Filament Authenticate + কাস্টমার সেশন হলে লগআউট → লগইন পেজ
                \App\Http\Middleware\EnsureSubscription::class,
            ])
            ->persistentMiddleware([\App\Http\Middleware\EnsureSubscription::class]);
    }
}
