<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Analytics\VisitorTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** স্টোরফ্রন্টের প্রতি পেজ ভিউ (Visitors রিপোর্টের জন্য) */
class VisitController extends Controller
{
    public function __invoke(Request $request, VisitorTracker $tracker): JsonResponse
    {
        // মডিউল বন্ধ থাকলে কিছু রেকর্ড হয় না (ব্রাউজারে error-ও যায় না)
        if (! \App\Support\Modules::enabled('visitors')) {
            return response()->json(['ok' => true]);
        }
        $data = $request->validate([
            'vid' => ['required', 'string', 'regex:/^[A-Za-z0-9\-]{8,64}$/'],
            'sid' => ['required', 'string', 'regex:/^[A-Za-z0-9\-]{8,64}$/'],
            'path' => ['required', 'string', 'max:500'],
            'referrer' => ['nullable', 'string', 'max:500'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:100'],
            'lang' => ['nullable', 'string', 'max:5'],
        ]);
        $tracker->record($data, $request->userAgent(), $request->ip());

        return response()->json(['ok' => true]);
    }
}
