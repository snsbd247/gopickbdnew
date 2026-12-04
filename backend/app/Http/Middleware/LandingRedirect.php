<?php

namespace App\Http\Middleware;

use App\Filament\Pages\Dashboard;
use App\Filament\Support\AdminNavigation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dashboard দেখার পার্মিশন নেই (যেমন Cashier) → লগইনের পরে প্রথম খোলা যায় এমন পেজে (POS ইত্যাদি)।
 * বাকি পেজ আটকায় প্রতিটা পেজের canAccess (রোলের পার্মিশন — App\Support\Permissions)।
 */
class LandingRedirect
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs(Dashboard::getRouteName()) && auth()->check() && ! Dashboard::canAccess()) {
            $home = AdminNavigation::homeUrl();

            return new \Illuminate\Http\RedirectResponse($home ?? \App\Filament\Pages\Account\MyProfile::getUrl());
        }

        return $next($request);
    }
}
