<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** সব রেসপন্সে নিরাপত্তা হেডার (clickjacking, MIME sniffing, রেফারার ফাঁস ঠেকাতে) */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;

        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // CSP — স্ক্রিপ্টে হাত না দিয়ে নিরাপদ অংশগুলো (ফ্রেমে বসানো, plugin, <base> দিয়ে লিংক ঘোরানো বন্ধ)
        if (! $h->has('Content-Security-Policy')) {
            $h->set('Content-Security-Policy', "frame-ancestors 'self'; object-src 'none'; base-uri 'self'");
        }
        $h->remove('X-Powered-By');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(self)');
        if ($request->isSecure() && app()->isProduction()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
