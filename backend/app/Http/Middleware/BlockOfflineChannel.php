<?php

namespace App\Http\Middleware;

use App\Support\SalesChannels;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** অনলাইন স্টোর বন্ধ থাকলে অনলাইন-শুধু অ্যাডমিন পেজ 404 (plan.md §১৪.গ) — শুধু মেনু লুকানো যথেষ্ট নয় */
class BlockOfflineChannel
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(SalesChannels::blockedRequest($request), 404);

        return $next($request);
    }
}
