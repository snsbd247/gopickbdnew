<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API-র ভাষা: ?lang=bn → X-Locale হেডার → ডিফল্ট en।
 * Accept-Language ইচ্ছা করে ব্যবহার হয় না, কারণ মালিকের সিদ্ধান্তে ডিফল্ট সবসময় English।
 */
class SetLocale
{
    /** v1.39.0: English only (owner's decision, 2026-12-22) */
    public const SUPPORTED = ['en'];

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale('en');

        return $next($request);
    }
}
