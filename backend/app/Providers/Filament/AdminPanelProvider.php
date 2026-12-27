<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName(fn () => \App\Support\Brand::name())
            // মালিকের স্যাম্পল (design/Dashboard.png): মেরুন সাইডবারে সাদা লোগো
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('3.6rem')
            ->favicon(fn () => \App\Support\Brand::favicon())
            ->font('Inter')
            ->darkMode(false)
            ->maxContentWidth(\Filament\Support\Enums\MaxWidth::Full)
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->globalSearchKeyBindings(['ctrl+k', 'command+k'])
            ->colors(fn () => [
                // মূল রং: Settings → Theme colors (না বদলালে #8F2252)
                'primary' => Color::hex(\App\Services\Theme\ThemeColors::adminBrand()),
                'danger' => Color::Rose,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'info' => Color::Sky,
                'gray' => \App\Services\Theme\ThemeColors::adminMono() ? Color::Zinc : Color::Stone,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->navigation(fn (NavigationBuilder $builder) => \App\Filament\Support\AdminNavigation::build($builder))
            ->renderHook(\Filament\View\PanelsRenderHook::TOPBAR_START, function (array $scopes) {
                [$title, $icon] = \App\Filament\Support\AdminNavigation::title($scopes);

                return view('filament.hooks.topbar-title', ['title' => $title, 'icon' => $icon]);
            })
            ->renderHook(\Filament\View\PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.hooks.topbar-help').view('filament.hooks.user-meta'))
            // প্রোফাইল মেনু: উপরে কার্ড (ছবি, নাম, ইমেইল, রোল), তারপর লিংক, শেষে লাল Sign out
            ->renderHook(\Filament\View\PanelsRenderHook::USER_MENU_PROFILE_BEFORE, fn () => view('filament.hooks.user-menu-header'))
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_END, fn () => view('filament.hooks.print-powered'))
            ->renderHook(\Filament\View\PanelsRenderHook::FOOTER, fn () => view('filament.hooks.admin-footer'))
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_START, fn () => view('filament.hooks.subscription-banner'))
            ->renderHook(\Filament\View\PanelsRenderHook::HEAD_END, fn () => view('filament.hooks.theme-vars'))
            // মোবাইলের নিচের ট্যাব বার (Dashboard, Orders, Products, POS, More)
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_END, fn () => view('filament.hooks.mobile-tabs'))
            ->userMenuItems([
                'profile' => \Filament\Navigation\MenuItem::make()->label('My profile')->icon('heroicon-o-user-circle')
                    ->url(fn () => \App\Filament\Pages\Account\MyProfile::getUrl()),
                'password' => \Filament\Navigation\MenuItem::make()->label('Change password')->icon('heroicon-o-key')
                    ->url(fn () => \App\Filament\Pages\Account\ChangePassword::getUrl()),
                'two-step' => \Filament\Navigation\MenuItem::make()->label('2-step login')->icon('heroicon-o-shield-check')
                    ->url(fn () => \App\Filament\Pages\Account\TwoStepLogin::getUrl())->visible(fn () => \App\Filament\Pages\Account\TwoStepLogin::canAccess()),
                'hr' => \Filament\Navigation\MenuItem::make()->label('My HR')->icon('heroicon-o-calendar-days')
                    ->url(fn () => \App\Filament\Pages\MyHr::getUrl())->visible(fn () => \App\Filament\Pages\MyHr::canAccess()),
                'website' => \Filament\Navigation\MenuItem::make()->label('Visit website')->icon('heroicon-o-globe-alt')
                    ->url(fn () => url('/'))->openUrlInNewTab()->visible(fn () => \App\Support\SalesChannels::online()),
                'logout' => \Filament\Navigation\MenuItem::make()->label('Sign out')->color('danger'),
            ])
            // Visit Website: ডেস্কটপে টপবারে বেলের বাঁয়ে (মালিক 2026-12-04); মোবাইলে সাইডবারের নিচে (টপবারে জায়গা নেই)
            // Multi-branch: কোন শাখার কাজ দেখছেন (একাধিক শাখা দেখার অনুমতি থাকলে বাছাই)
            ->renderHook(\Filament\View\PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => view('filament.hooks.branch-switcher'))
            ->renderHook(\Filament\View\PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn () => view('filament.hooks.visit-website', ['top' => true]))
            ->renderHook(\Filament\View\PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('filament.hooks.visit-website'))
            ->renderHook(\Filament\View\PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('filament.hooks.sidebar-accordion'))
            // নতুন অর্ডারের পপ-আপ (সব অ্যাডমিন পেজে)
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_END, fn () => \Illuminate\Support\Facades\Blade::render("@livewire('new-order-alert')"))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                \App\Filament\Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([])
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
                \App\Http\Middleware\EnsureSubscription::class, // মেয়াদ শেষ → Developer ছাড়া সবাই "মেয়াদ শেষ" পেজে (অন্য রিডাইরেক্টের আগে)
                \App\Http\Middleware\EnsureTwoFactor::class, // Authenticator কোড (v1.49.0)
                \App\Http\Middleware\LandingRedirect::class,
                \App\Http\Middleware\BlockOfflineChannel::class,
            ])
            ->persistentMiddleware([\App\Http\Middleware\EnsureSubscription::class, \App\Http\Middleware\EnsureTwoFactor::class]); // Livewire অনুরোধেও
    }
}
