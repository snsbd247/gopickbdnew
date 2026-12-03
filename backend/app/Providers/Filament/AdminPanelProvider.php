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
            ->colors([
                // UI.md v2 টোকেন: primary #8F2252
                'primary' => Color::hex('#8F2252'),
                'danger' => Color::Rose,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'info' => Color::Sky,
                'gray' => Color::Stone,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->navigation(fn (NavigationBuilder $builder) => \App\Filament\Support\AdminNavigation::build($builder))
            ->renderHook(\Filament\View\PanelsRenderHook::TOPBAR_START, function (array $scopes) {
                [$title, $icon] = \App\Filament\Support\AdminNavigation::title($scopes);

                return view('filament.hooks.topbar-title', ['title' => $title, 'icon' => $icon]);
            })
            ->renderHook(\Filament\View\PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.hooks.topbar-help').view('filament.hooks.user-meta'))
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
                Authenticate::class,
                \App\Http\Middleware\CashierOnly::class,
                \App\Http\Middleware\BlockOfflineChannel::class,
            ]);
    }
}
