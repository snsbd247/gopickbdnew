<?php

namespace App\Http\Controllers;

use App\Models\OrderFeedback;
use App\Services\Feedback\Feedback;
use App\Support\SalesChannels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/** কাস্টমারের ফিডব্যাক পাতা: /r/{token} */
class FeedbackController extends Controller
{
    public function show(string $token): Response
    {
        $f = $this->find($token);

        return response()->view('feedback', ['f' => $f, 'items' => SalesChannels::online()
            ? $f->order->items()->whereNotNull('product_id')->get()->unique('product_id')->take(10) : collect()])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $r, Feedback $svc, string $token): RedirectResponse
    {
        $f = $this->find($token);
        $d = $r->validate([
            'rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:2000'],
            'p' => ['nullable', 'array', 'max:10'], 'p.*.rating' => ['nullable', 'integer', 'between:1,5'], 'p.*.comment' => ['nullable', 'string', 'max:1000'],
        ], ['rating.required' => 'Please choose the stars first.']);
        try {
            $svc->answer($f, (int) $d['rating'], $d['comment'] ?? null, $d['p'] ?? []);
        } catch (RuntimeException) {
            // দুবার চাপলে — ধন্যবাদ পাতাই দেখায়
        }

        return redirect('/r/'.$token);
    }

    private function find(string $token): OrderFeedback
    {
        abort_unless(Feedback::on(), 404);

        return OrderFeedback::with('order')->where('token', $token)->whereHas('order')->firstOrFail();
    }
}
