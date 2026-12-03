<?php

namespace App\Http\Middleware;

use App\Filament\Pages\Pos\PointOfSale;
use App\Filament\Support\AdminNavigation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** শুধু Cashier রোলের ইউজার অ্যাডমিনে শুধু POS পেজ খুলতে পারে; বাকি সব → POS */
class CashierOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AdminNavigation::cashierOnly() && ! $request->routeIs(PointOfSale::getRouteName(), 'filament.admin.auth.*',
            \App\Filament\Pages\Account\MyProfile::getRouteName(), \App\Filament\Pages\Account\ChangePassword::getRouteName(),
            \App\Filament\Pages\MisReports::getRouteName())) { // নিজের বিক্রির রিপোর্ট
            return redirect()->to(PointOfSale::getUrl());
        }

        return $next($request);
    }
}
