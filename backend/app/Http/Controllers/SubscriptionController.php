<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Brand;
use App\Support\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** "সাবস্ক্রিপশনের মেয়াদ শেষ" পেজ (v1.38.0) — স্টাফ লগইন করলে এখানে আসে; Developer বা মেয়াদ থাকলে অ্যাডমিনে ফেরত */
class SubscriptionController extends Controller
{
    public function expired(Request $request)
    {
        $u = $request->user();
        if (! $u instanceof User || $u->type === User::TYPE_CUSTOMER) {
            return new \Illuminate\Http\RedirectResponse(url('/admin/login'));
        }
        if (! Subscription::blocks($u)) {
            return new \Illuminate\Http\RedirectResponse(url($u->isVendor() ? '/vendor' : '/admin'));
        }

        return response()->view('subscription-expired', [
            'name' => Brand::name(),
            'logo' => Brand::logo(),
            'brand' => \App\Services\Theme\ThemeColors::adminBrand(),
            'expired' => Subscription::expiresOn(),
            'pay' => Subscription::payment(),
        ], 402)->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request)
    {
        $vendor = $request->user()?->isVendor();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return new \Illuminate\Http\RedirectResponse(url($vendor ? '/vendor/login' : '/admin/login'));
    }
}
