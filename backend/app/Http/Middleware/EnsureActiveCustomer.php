<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * /api/me — বন্ধ করা অ্যাকাউন্টের পুরনো সেশন/remember-cookie আর চলবে না; শুধু কাস্টমার অ্যাকাউন্ট।
 */
class EnsureActiveCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if ($u && ! $u->is_active) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
            }
        }
        // অ্যাডমিন/ভেন্ডর সেশন (একই guard) — লগআউট না করে শুধু স্টোরফ্রন্ট অ্যাকাউন্ট নয় বলে জানানো
        if (! $u || ! $u->is_active || $u->type !== User::TYPE_CUSTOMER) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }
}
