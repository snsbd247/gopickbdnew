<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:191'],
            'website' => ['nullable', 'max:0'], // honeypot — বট ভরলে রিজেক্ট
        ]);

        NewsletterSubscriber::firstOrCreate(
            ['email' => mb_strtolower($data['email'])],
            ['locale' => app()->getLocale(), 'ip' => $request->ip()],
        );

        return response()->json(['ok' => true]);
    }
}
