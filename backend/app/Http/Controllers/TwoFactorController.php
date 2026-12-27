<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Security\TwoFactor;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/** লগইনের দ্বিতীয় ধাপ: ৬ অঙ্কের কোড চাওয়ার পেজ */
class TwoFactorController extends Controller
{
    public const MAX_TRIES = 5;

    public function show(Request $request, TwoFactor $tfa)
    {
        $u = $request->user();
        if (! $u instanceof User || ! $u->isAdmin()) {
            return new RedirectResponse(url('/admin/login'));
        }
        if (! $tfa->enabled($u) || $tfa->passed($u, $request)) {
            return new RedirectResponse(url('/admin'));
        }

        return response()->view('two-factor', ['name' => Brand::name(), 'logo' => Brand::logo(), 'brand' => \App\Services\Theme\ThemeColors::adminBrand(),
            'user' => $u, 'days' => TwoFactor::TRUST_DAYS])->header('Cache-Control', 'no-store');
    }

    public function verify(Request $request, TwoFactor $tfa)
    {
        $u = $request->user();
        if (! $u instanceof User || ! $u->isAdmin()) {
            return new RedirectResponse(url('/admin/login'));
        }
        $key = 'tfa:'.$u->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            return back()->withErrors(['code' => 'Too many wrong codes. Try again in '.(int) ceil(RateLimiter::availableIn($key) / 60).' minute(s).']);
        }
        if (! $tfa->check($u, mb_substr((string) $request->input('code'), 0, 40))) {
            RateLimiter::hit($key, 600);
            Log::channel('security')->warning('Wrong 2-step code', ['user_id' => $u->id, 'ip' => $request->ip()]);

            return back()->withErrors(['code' => 'This code is not correct. Wait for the next code in the app and try again.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $tfa->markPassed($u, $request->boolean('trust'));
        $to = (string) $request->session()->pull('url.intended', url('/admin'));

        return new RedirectResponse(str_starts_with($to, url('/').'/') ? $to : url('/admin'));
    }
}
