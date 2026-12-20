<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Push\Push;
use App\Services\Push\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Customer app (PWA) — ফোনে নোটিফিকেশনের অনুমতি সেভ/বাদ, আর service worker-এর বার্তা আনা (v1.31.0) */
class PushController extends Controller
{
    public function subscribe(Request $request, Push $push): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000'],
            'keys.p256dh' => ['nullable', 'string', 'max:120'],
            'keys.auth' => ['nullable', 'string', 'max:40'],
        ]);
        // শুধু ব্রাউজারের আসল push সার্ভিস (অন্য ঠিকানায় সার্ভার রিকোয়েস্ট পাঠাবে না)
        if (! WebPush::allowedEndpoint($data['endpoint'])) {
            return response()->json(['message' => __('This browser is not supported for notifications.')], 422);
        }
        $u = $request->user('sanctum');
        $customer = $u && $u->is_active && $u->type === User::TYPE_CUSTOMER ? $u : null;
        $push->subscribe($data['endpoint'], $data['keys']['p256dh'] ?? null, $data['keys']['auth'] ?? null,
            $customer, app()->getLocale(), $request->userAgent());

        return response()->json(['ok' => true, 'orders' => $customer !== null]);
    }

    public function unsubscribe(Request $request, Push $push): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);
        $push->unsubscribe($data['endpoint']);

        return response()->json(['ok' => true]);
    }

    public function inbox(Request $request, Push $push): JsonResponse
    {
        $h = (string) $request->query('h', '');
        if (! preg_match('/^[a-f0-9]{64}$/', $h)) {
            return response()->json(['messages' => []]);
        }

        return response()->json(['messages' => $push->inbox($h)], 200, ['Cache-Control' => 'no-store']);
    }
}
