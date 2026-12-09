<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * এক ঠিকানা (SEO অডিট 2026-12-09): http → https আর www.<ডোমেইন> → <ডোমেইন> (APP_URL অনুযায়ী), 301।
 * শুধু production-এ, আর শুধু GET/HEAD (ফর্ম/পেমেন্ট কলব্যাক ভাঙবে না)। APP_URL-এর হোস্ট না মিললে
 * (যেমন অন্য ডোমেইন, IP, localhost) কিছুই করে না — তাই যেকোনো ক্লায়েন্টের ইনস্টলে নিরাপদ।
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->isProduction() || ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }
        $app = parse_url((string) config('app.url'));
        $host = strtolower((string) ($app['host'] ?? ''));
        $scheme = strtolower((string) ($app['scheme'] ?? 'https'));
        if ($host === '') {
            return $next($request);
        }

        $reqHost = strtolower($request->getHost());
        $wrongHost = $reqHost === 'www.'.$host;
        $wrongScheme = $scheme === 'https' && ! $request->isSecure() && in_array($reqHost, [$host, 'www.'.$host], true);
        if ($wrongHost || $wrongScheme) {
            return redirect()->away($scheme.'://'.$host.$request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
