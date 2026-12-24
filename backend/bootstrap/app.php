<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // হাজিরা মেশিন (মডিউল biometric) — middleware ছাড়া
        then: fn () => \Illuminate\Support\Facades\Route::group([], base_path('routes/iclock.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // React SPA একই ডোমেইনে: Sanctum cookie-ভিত্তিক লগইন (CSRF সুরক্ষাসহ)
        $middleware->statefulApi();
        $middleware->alias(['module' => \App\Http\Middleware\EnsureModule::class]);
        // Facebook Pixel-এর কুকি (Laravel-এর encrypted কুকি নয়) — CAPI-র জন্য যেমন আছে তেমন পড়তে হবে
        $middleware->encryptCookies(except: ['_fbp', '_fbc']);
        // SSLCommerz কাস্টমারের ব্রাউজার দিয়ে POST করে ফেরায় (CSRF টোকেন থাকে না) — টাকা জমা হয় শুধু সার্ভার-যাচাইয়ে
        $middleware->validateCsrfTokens(except: ['payments/sslcommerz/*']);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        // http → https, www → মূল ডোমেইন (APP_URL অনুযায়ী, শুধু production)
        $middleware->web(prepend: [\App\Http\Middleware\CanonicalHost::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
