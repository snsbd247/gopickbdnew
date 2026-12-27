<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Security\TwoFactor;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * দুই ধাপের লগইন: চালু থাকলে কোড না দেয়া পর্যন্ত অ্যাডমিন আর প্রিন্ট পেজ বন্ধ (যেভাবেই লগইন হোক, ওয়েবসাইটের লগইনসহ)।
 * রোলে বাধ্যতামূলক কিন্তু চালু করেনি → আগে চালু করার পেজ।
 */
class EnsureTwoFactor
{
    public const SETUP = 'admin/profile/two-step';

    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if (! $u instanceof User || ! $u->isAdmin() || \App\Sync\Node::isLocal() || $request->is('admin/logout')) {
            return $next($request);
        }
        $tfa = app(TwoFactor::class);
        if ($tfa->enabled($u)) {
            if ($tfa->passed($u, $request)) {
                return $next($request);
            }
            $to = route('two-factor.challenge');
        } elseif ($tfa->required($u) && ! $request->is(self::SETUP)) {
            $to = url(self::SETUP);
        } else {
            return $next($request);
        }
        if ($request->hasHeader('X-Livewire') || $request->expectsJson()) {
            return response()->json(['message' => '2-step login needed', 'redirect' => $to], 419); // Livewire: "page expired" → রিফ্রেশ
        }
        if ($request->isMethod('GET')) {
            session()->put('url.intended', $request->fullUrl());
        }

        return new RedirectResponse($to);
    }
}
