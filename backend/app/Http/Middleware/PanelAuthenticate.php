<?php

namespace App\Http\Middleware;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;

/**
 * Filament-এর Authenticate, একটা পার্থক্যসহ: ওয়েবসাইট আর অ্যাডমিন একই সেশন (web guard) ব্যবহার করে,
 * তাই ওয়েবসাইটে কাস্টমার হিসেবে লগইন থাকা ব্রাউজারে `/admin` খুললে আগে 403 আসত, লগইন পেজই আসত না।
 * এখন কাস্টমারকে লগআউট করে প্যানেলের লগইন পেজে পাঠানো হয়। স্টাফ/ভেন্ডরের জন্য আগের মতোই (403)।
 */
class PanelAuthenticate extends Authenticate
{
    protected function authenticate($request, array $guards): void
    {
        $user = Filament::auth()->user();
        if ($user instanceof User && $user->type === User::TYPE_CUSTOMER && ! $user->canAccessPanel(Filament::getCurrentPanel())) {
            Filament::auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $this->unauthenticated($request, $guards);
        }

        parent::authenticate($request, $guards);
    }
}
