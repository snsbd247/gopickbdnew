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
    public const SUPPORTED = ['en', 'bn'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->query('lang') ?? $request->header('X-Locale') ?? 'en';

        app()->setLocale(in_array($locale, self::SUPPORTED, true) ? $locale : 'en');

        return $next($request);
    }
}
