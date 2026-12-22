<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Subscription;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * সাবস্ক্রিপশনের মেয়াদ (+ গ্রেস) শেষ হলে Developer ছাড়া কেউ অ্যাডমিন/ভেন্ডর প্যানেল, POS বা প্রিন্ট ব্যবহার করতে পারবে না:
 * সাধারণ পেজ → "মেয়াদ শেষ" পেজে রিডাইরেক্ট; Livewire-এর ভেতরের অনুরোধ → 402 (ব্রাউজারের স্ক্রিপ্ট ওই পেজে নিয়ে যায়)।
 * লগইন না থাকলে কিছু করে না (লগইন পেজ খোলা থাকে)।
 */
class EnsureSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if ($u instanceof User && $u->type !== User::TYPE_CUSTOMER && Subscription::blocks($u)) {
            $to = route('subscription.expired');
            if ($request->hasHeader('X-Livewire') || $request->expectsJson()) {
                return response()->json(['message' => 'Subscription expired', 'redirect' => $to], 402);
            }

            return new \Illuminate\Http\RedirectResponse($to); // redirect() Livewire-এর ভেতরে Redirector দেয়
        }

        return $next($request);
    }
}
