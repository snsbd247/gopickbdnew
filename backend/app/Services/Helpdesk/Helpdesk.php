<?php

namespace App\Services\Helpdesk;

use App\Jobs\SendTicketSms;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\Modules;
use App\Support\Phone;
use Filament\Notifications\Actions\Action as NotifAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Helpdesk (মডিউল `helpdesk`, plan.md §১৪.জ-৪, v1.26.0)।
 *
 * - টিকিট খোলে কাস্টমার (অ্যাকাউন্ট থেকে) বা স্টাফ (ফোনে বললে)। নম্বর TK-{id+1000}।
 * - স্ট্যাটাস: open (স্টাফের উত্তর বাকি) → pending (কাস্টমারের উত্তর বাকি) → solved / closed।
 *   স্টাফ উত্তর দিলে pending; কাস্টমার উত্তর দিলে open (solved হলেও আবার খোলে); closed হলে আর উত্তর নয়।
 * - ভেতরের নোট (note) কাস্টমার কখনো দেখে না।
 * - সময়: প্রথম উত্তর (`first_response_at`), সমাধান (`solved_at`) — তালিকায় গড় দেখায়।
 * - নতুন টিকিট / কাস্টমারের উত্তর → স্টাফকে অ্যাডমিনের বেলে খবর (যাকে দেয়া, নইলে Helpdesk-এর অনুমতি আছে এমন সবাই)।
 */
class Helpdesk
{
    public const MODULE = 'helpdesk';

    /** এত ঘণ্টার মধ্যে প্রথম উত্তর না দিলে "Late" */
    public const FIRST_REPLY_HOURS = 24;

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! \App\Sync\Node::isLocal();
    }

    /**
     * $data: name, phone, subject, category, body, order_no?, priority?
     *
     * @param  string  $source  website | phone | admin
     */
    public function open(array $data, string $source, ?User $customerUser = null, ?User $staff = null): Ticket
    {
        if (! static::on()) {
            throw new RuntimeException('Helpdesk is not available.');
        }
        $phone = Phone::normalize((string) ($data['phone'] ?? ''));
        if (! $phone || ! preg_match('/^01\d{9}$/', $phone)) {
            throw new RuntimeException('Enter a valid mobile number.');
        }
        $subject = trim((string) ($data['subject'] ?? ''));
        $body = trim((string) ($data['body'] ?? ''));
        if ($subject === '' || $body === '') {
            throw new RuntimeException('Write the subject and the message.');
        }
        $category = isset(Ticket::CATEGORIES[$data['category'] ?? '']) ? $data['category'] : 'other';

        // অর্ডার: কাস্টমার শুধু নিজের অর্ডার জুড়তে পারে
        $order = null;
        if (! empty($data['order_no'])) {
            $order = Order::where('order_no', ltrim(trim((string) $data['order_no']), '#'))
                ->when($customerUser, fn ($q) => $q->where(fn ($w) => $w->where('user_id', $customerUser->id)->orWhere('phone', $phone)))->first();
            if (! $order) {
                throw new RuntimeException('Order not found.');
            }
        }

        $ticket = DB::transaction(function () use ($data, $source, $customerUser, $staff, $phone, $subject, $body, $category, $order) {
            $customer = Customer::where('phone', $phone)->first();
            $t = Ticket::create([
                'no' => 'TK-tmp-'.bin2hex(random_bytes(4)),
                'customer_id' => $customer?->id ?? $order?->customer_id, 'user_id' => $customerUser?->id, 'order_id' => $order?->id,
                'name' => mb_substr(trim((string) ($data['name'] ?? '')) ?: ($customer?->name ?? 'Customer'), 0, 120),
                'phone' => $phone, 'subject' => mb_substr($subject, 0, 160), 'category' => $category,
                'priority' => isset(Ticket::PRIORITIES[$data['priority'] ?? '']) ? $data['priority'] : 'normal',
                'status' => Ticket::OPEN, 'source' => $source, 'created_by' => $staff?->id, 'last_message_at' => now(),
            ]);
            $t->update(['no' => 'TK-'.($t->id + 1000)]);
            $t->messages()->create(['author' => TicketMessage::CUSTOMER, 'user_id' => $customerUser?->id ?? $staff?->id, 'body' => mb_substr($body, 0, 5000)]);

            return $t;
        });
        if (! $staff) {
            $this->tellStaff($ticket, 'New support ticket '.$ticket->no, $ticket->name.' · '.$ticket->subject);
        }

        return $ticket;
    }

    /** কাস্টমারের উত্তর (নিজের অ্যাকাউন্ট থেকে) */
    public function customerReply(Ticket $t, string $body, ?User $user): TicketMessage
    {
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Write a message.');
        }
        if ($t->status === Ticket::CLOSED) {
            throw new RuntimeException('This ticket is closed. Please open a new one.');
        }
        $m = $t->messages()->create(['author' => TicketMessage::CUSTOMER, 'user_id' => $user?->id, 'body' => mb_substr($body, 0, 5000)]);
        $t->update(['status' => Ticket::OPEN, 'solved_at' => null, 'last_message_at' => now()]);
        $this->tellStaff($t, 'Customer replied on '.$t->no, $t->name.' · '.$t->subject);

        return $m;
    }

    /** স্টাফের উত্তর বা ভেতরের নোট। $solve = উত্তর দিয়ে Solved করা; $sms = কাস্টমারকে SMS-এ খবর */
    public function staffReply(Ticket $t, string $body, User $by, bool $note = false, bool $solve = false, bool $sms = false): TicketMessage
    {
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Write a message.');
        }
        if ($t->status === Ticket::CLOSED && ! $note) {
            throw new RuntimeException('This ticket is closed. Reopen it to reply.');
        }

        return DB::transaction(function () use ($t, $body, $by, $note, $solve, $sms) {
            $m = $t->messages()->create(['author' => $note ? TicketMessage::NOTE : TicketMessage::STAFF, 'user_id' => $by->id, 'body' => mb_substr($body, 0, 5000)]);
            if ($note) {
                return $m;
            }
            $t->update([
                'status' => $solve ? Ticket::SOLVED : Ticket::PENDING,
                'solved_at' => $solve ? now() : null,
                'first_response_at' => $t->first_response_at ?? now(),
                'assigned_to' => $t->assigned_to ?? $by->id,
                'last_message_at' => now(),
            ]);
            if ($sms) {
                SendTicketSms::dispatch($t->id, $this->smsText($t))->afterCommit();
                $m->update(['sms_sent' => true]);
            }

            return $m;
        });
    }

    /** SMS-এ পুরো উত্তর নয় — ছোট খবর + কোথায় দেখবেন */
    public function smsText(Ticket $t): string
    {
        $where = $t->user_id ? ' See it in your account on '.preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')).'.' : '';

        return \App\Support\Brand::name().': we replied to your support ticket '.$t->no.'.'.$where;
    }

    public function assign(Ticket $t, ?int $userId, User $by): void
    {
        $user = $userId ? User::where('type', User::TYPE_ADMIN)->find($userId) : null;
        if ($userId && ! $user) {
            throw new RuntimeException('Staff not found.');
        }
        $t->update(['assigned_to' => $user?->id]);
        $t->messages()->create(['author' => TicketMessage::SYSTEM, 'user_id' => $by->id, 'body' => $user ? 'Assigned to '.$user->name : 'Unassigned']);
        if ($user && $user->id !== $by->id) {
            $this->notify(collect([$user]), $t, 'Ticket '.$t->no.' assigned to you', $t->name.' · '.$t->subject);
        }
    }

    public function setStatus(Ticket $t, string $status, ?User $by): void
    {
        if (! isset(Ticket::STATUSES[$status])) {
            throw new RuntimeException('Unknown status.');
        }
        $solvedNow = in_array($status, [Ticket::SOLVED, Ticket::CLOSED], true);
        $t->update(['status' => $status, 'solved_at' => $solvedNow ? ($t->solved_at ?? now()) : null]);
        $t->messages()->create(['author' => TicketMessage::SYSTEM, 'user_id' => $by?->id,
            'body' => ($by && $by->type === User::TYPE_ADMIN ? '' : 'Customer: ').'Status → '.Ticket::STATUSES[$status]]);
    }

    /** প্রথম উত্তর দেরি: খোলা, কোনো উত্তর নেই, FIRST_REPLY_HOURS পার */
    public static function lateQuery()
    {
        return Ticket::where('status', Ticket::OPEN)->whereNull('first_response_at')->where('created_at', '<', now()->subHours(self::FIRST_REPLY_HOURS));
    }

    public static function totals(): array
    {
        $since = now()->subDays(30);
        $resp = Ticket::whereNotNull('first_response_at')->where('created_at', '>=', $since)->get(['created_at', 'first_response_at']);
        $solve = Ticket::whereNotNull('solved_at')->where('created_at', '>=', $since)->get(['created_at', 'solved_at']);
        $avg = fn ($rows, $col) => $rows->isEmpty() ? null : round($rows->avg(fn ($r) => $r->created_at->diffInMinutes($r->{$col})) / 60, 1);

        return [
            'open' => Ticket::where('status', Ticket::OPEN)->count(),
            'unassigned' => Ticket::whereIn('status', [Ticket::OPEN, Ticket::PENDING])->whereNull('assigned_to')->count(),
            'late' => static::lateQuery()->count(),
            'solved_month' => Ticket::whereIn('status', [Ticket::SOLVED, Ticket::CLOSED])->where('solved_at', '>=', now()->startOfMonth())->count(),
            'avg_first_reply_h' => $avg($resp, 'first_response_at'),
            'avg_solve_h' => $avg($solve, 'solved_at'),
        ];
    }

    /** "2.5 h" / "45 min" / "3 days" */
    public static function hours(?float $h): string
    {
        return match (true) {
            $h === null => '—',
            $h < 1 => max(1, (int) round($h * 60)).' min',
            $h < 48 => rtrim(rtrim(number_format($h, 1), '0'), '.').' h',
            default => round($h / 24, 1).' days',
        };
    }

    private function tellStaff(Ticket $t, string $title, string $body): void
    {
        $users = $t->assigned_to
            ? User::whereKey($t->assigned_to)->where('is_active', true)->get()
            : User::where('type', User::TYPE_ADMIN)->where('is_active', true)->get()->filter(fn (User $u) => \App\Support\Permissions::allows($u, 'helpdesk', 'view'));
        $this->notify($users, $t, $title, $body);
    }

    private function notify($users, Ticket $t, string $title, string $body): void
    {
        if ($users->isEmpty()) {
            return;
        }
        rescue(fn () => Notification::make()->title($title)->body($body)->icon('heroicon-o-lifebuoy')->iconColor('warning')
            ->actions([NotifAction::make('view')->label('Open ticket')->url(\App\Filament\Resources\TicketResource::getUrl('view', ['record' => $t]))->markAsRead()])
            ->sendToDatabase($users), report: true);
    }
}
