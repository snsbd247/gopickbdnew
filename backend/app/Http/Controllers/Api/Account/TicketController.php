<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\Helpdesk\Helpdesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** কাস্টমারের সাপোর্ট টিকিট (মডিউল helpdesk, v1.26.0) — শুধু নিজের অ্যাকাউন্টের টিকিট; ভেতরের নোট কখনো নয় */
class TicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (! Helpdesk::on()) {
            return response()->json(['enabled' => false, 'data' => [], 'categories' => []]);
        }
        $list = Ticket::where('user_id', $request->user()->id)->latest('last_message_at')->limit(50)->get();

        return response()->json(['enabled' => true, 'categories' => array_keys(Ticket::CATEGORIES),
            'data' => $list->map(fn (Ticket $t) => self::head($t))->values()]);
    }

    public function show(Request $request, string $no): JsonResponse
    {
        abort_unless(Helpdesk::on(), 404);
        $t = $this->mine($request, $no);

        return response()->json(['data' => self::full($t)]);
    }

    public function store(Request $request, Helpdesk $desk): JsonResponse
    {
        abort_unless(Helpdesk::on(), 403);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_keys(Ticket::CATEGORIES))],
            'order_no' => ['nullable', 'string', 'max:40'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
        $user = $request->user();
        // খোলা টিকিট সীমা: একই সময়ে ১০টার বেশি নয় (স্প্যাম ঠেকাতে)
        if (Ticket::where('user_id', $user->id)->whereIn('status', [Ticket::OPEN, Ticket::PENDING])->count() >= 10) {
            throw ValidationException::withMessages(['subject' => 'You have too many open tickets. Please wait for a reply.']);
        }
        try {
            $t = $desk->open($data + ['name' => $user->name, 'phone' => $user->phone], 'website', $user);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages([str_contains($e->getMessage(), 'Order') ? 'order_no' : 'subject' => $e->getMessage()]);
        }

        return response()->json(['data' => self::full($t->fresh())], 201);
    }

    /** body দিলে উত্তর; action=close দিলে বন্ধ */
    public function update(Request $request, string $no, Helpdesk $desk): JsonResponse
    {
        abort_unless(Helpdesk::on(), 403);
        $data = $request->validate(['body' => ['nullable', 'string', 'max:5000'], 'action' => ['nullable', Rule::in(['close'])]]);
        $t = $this->mine($request, $no);
        try {
            if (($data['action'] ?? null) === 'close') {
                if ($t->status !== Ticket::CLOSED) {
                    $desk->setStatus($t, Ticket::CLOSED, $request->user());
                }
            } else {
                $desk->customerReply($t, (string) ($data['body'] ?? ''), $request->user());
            }
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['body' => $e->getMessage()]);
        }

        return response()->json(['data' => self::full($t->fresh())]);
    }

    private function mine(Request $request, string $no): Ticket
    {
        return Ticket::where('user_id', $request->user()->id)->where('no', $no)->firstOrFail();
    }

    private static function head(Ticket $t): array
    {
        return ['no' => $t->no, 'subject' => $t->subject, 'category' => $t->category, 'status' => $t->status,
            'order_no' => $t->order?->order_no, 'last_message_at' => $t->last_message_at?->toIso8601String(), 'created_at' => $t->created_at?->toIso8601String()];
    }

    private static function full(Ticket $t): array
    {
        $msgs = $t->messages()->whereIn('author', [TicketMessage::CUSTOMER, TicketMessage::STAFF])->get();

        return self::head($t) + ['messages' => $msgs->map(fn (TicketMessage $m) => [
            'from' => $m->author === TicketMessage::STAFF ? 'staff' : 'me', 'body' => $m->body, 'at' => $m->created_at?->toIso8601String(),
        ])->values()];
    }
}
