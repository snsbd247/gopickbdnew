<?php

namespace App\Services\Due;

use App\Jobs\SendDueReminder;
use App\Models\Customer;
use App\Models\DemoRecord;
use App\Models\DueInstalment;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\User;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Support\Branches;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Due book (মডিউল `due_book`, plan.md §১৪.জ, মালিক 2026-12-20)।
 *
 * বাকি = দোকানের (POS) বিক্রি, ডেলিভার্ড, payment_status unpaid/partial — POS-এর আগের নিয়মই।
 * আদায় হয় `PosService::collectDue` দিয়ে (পুরনো বিল আগে, হিসাবের খাতাও আগের মতো)।
 * কিস্তি বিলের উপর; কোন কিস্তি শোধ হলো তা বিলের পেমেন্ট থেকে হিসাব হয়, আলাদা লেখা লাগে না।
 * SMS রিমাইন্ডার শুধু মূল সাইট থেকে (queue job), লগ `notification_logs` (template_key `due_reminder`)।
 */
class DueBook
{
    public const MODULE = 'due_book';

    public const TEMPLATE_KEY = 'due_reminder';

    public const DEFAULT_MESSAGE = 'Dear {name}, you have Tk {due} due at {shop}. {next}Please pay at your earliest. Thank you.';

    public const MAX_AUTO_PER_DAY = 300;

    public function __construct(private SettingsRepository $settings) {}

    /** মডিউল চালু + POS চালু (বাকি আসে দোকানের বিক্রি থেকে) */
    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && Modules::enabled('pos');
    }

    /** SMS যায় শুধু মূল সাইট থেকে (শাখার PC থেকে বাইরে কিছু যায় না) */
    public static function canSend(): bool
    {
        return ! \App\Sync\Node::isLocal();
    }

    // ---------------------------------------------------------------- বাকির হিসাব

    /** প্রতিটা বাকি বিলের বাকি (SQL) — শাখার ফিল্টারসহ */
    public static function dueOrders(): QueryBuilder
    {
        $paid = DB::table('order_payments')->selectRaw('order_id, sum(amount) a')->where('method', '!=', 'wallet')->groupBy('order_id');

        return Branches::apply(DB::table('orders'), 'orders.branch_id')->whereNull('orders.deleted_at')
            ->whereIn('orders.source', Order::COUNTER_SOURCES)->where('orders.status', Order::DELIVERED)
            ->whereIn('orders.payment_status', ['unpaid', 'partial'])->whereNotNull('orders.customer_id')
            ->leftJoinSub($paid, 'pd', 'pd.order_id', '=', 'orders.id')
            ->leftJoinSub(Order::returnCreditSql(), 'rc', 'rc.order_id', '=', 'orders.id'); // ফেরত মালের দাম (Order::posDue-এর মতো)
    }

    private const DUE_SQL = 'orders.total - orders.wallet_used - coalesce(pd.a, 0) - coalesce(rc.credit, 0)';

    /** কাস্টমার প্রতি: due, bills, oldest (সবচেয়ে পুরনো বাকি বিলের তারিখ) */
    public static function perCustomer(): QueryBuilder
    {
        return static::dueOrders()
            ->selectRaw('orders.customer_id, sum('.self::DUE_SQL.') as due, count(*) as bills, min(orders.created_at) as oldest')
            ->groupBy('orders.customer_id')
            ->havingRaw('sum('.self::DUE_SQL.') > 0.009');
    }

    /** Due book তালিকার কোয়েরি (কাস্টমার + due/bills/oldest/last_paid) */
    public static function customers(): Builder
    {
        $lastPaid = DB::table('order_payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')
            ->whereColumn('o.customer_id', 'customers.id')->where('p.is_due_collection', true)->selectRaw('max(p.created_at)');

        return Customer::query()
            ->joinSub(static::perCustomer(), 'd', 'd.customer_id', '=', 'customers.id')
            ->select('customers.*', 'd.due', 'd.bills', 'd.oldest')
            ->selectSub($lastPaid, 'last_paid');
    }

    /** কার্ডের সংখ্যা */
    public static function totals(): array
    {
        $rows = DB::query()->fromSub(static::perCustomer(), 'x')->selectRaw('count(*) c, coalesce(sum(due), 0) d')->first();
        $collected = Branches::applyOrders(DB::table('order_payments'), 'order_payments.order_id')
            ->where('is_due_collection', true)->where('created_at', '>=', now()->startOfMonth())->sum('amount');

        return [
            'customers' => (int) ($rows->c ?? 0),
            'due' => round((float) ($rows->d ?? 0), 2),
            'collected_month' => round((float) $collected, 2),
            'overdue' => static::overdueInstalments()->count(),
        ];
    }

    /** একটা কাস্টমারের বাকি বিলগুলো (পুরনো আগে) */
    public static function billsOf(Customer $c, bool $withPlanOnly = false): Collection
    {
        return Order::where('customer_id', $c->id)->whereIn('source', Order::COUNTER_SOURCES)->where('status', Order::DELIVERED)
            ->whereIn('payment_status', ['unpaid', 'partial'])->when($withPlanOnly, fn ($q) => $q->has('dueInstalments'))->orderBy('id')->with('dueInstalments')->get()
            ->filter(fn (Order $o) => $o->posDue() > 0)->values();
    }

    // ---------------------------------------------------------------- কিস্তি

    /**
     * কিস্তি বানানো: বিলের এখনকার বাকি সমান ভাগে, প্রথম তারিখ থেকে প্রতি $everyDays দিনে।
     * আগের কিস্তি থাকলে বদলে যায়। $count = 0 হলে কিস্তি মুছে যায়।
     */
    public function makePlan(Order $o, int $count, string $firstDate, int $everyDays, ?User $by, bool $emi = false): Collection
    {
        if (! $emi && \App\Models\EmiPlan::where('order_id', $o->id)->exists()) {
            throw new RuntimeException('This bill is on EMI. Change it from the EMI list.');
        }
        if (! $o->isCounterSale() || $o->status !== Order::DELIVERED || ! in_array($o->payment_status, ['unpaid', 'partial'], true)) {
            throw new RuntimeException('This bill has no due.');
        }

        return DB::transaction(function () use ($o, $count, $firstDate, $everyDays, $by, $emi) {
            DueInstalment::where('order_id', $o->id)->get()->each->delete();
            if ($count === 0) {
                return collect();
            }
            if ($count < 2 || $count > ($emi ? \App\Services\Emi\Emi::MAX_MONTHS : 24) || $everyDays < 1 || $everyDays > 92) {
                throw new RuntimeException('Choose 2 to 24 instalments.');
            }
            $due = $o->posDue();
            if ($due <= 0) {
                throw new RuntimeException('This bill has no due.');
            }
            $first = CarbonImmutable::parse($firstDate)->startOfDay();
            if ($first->lt(today())) {
                throw new RuntimeException('The first date cannot be in the past.');
            }
            $each = floor($due / $count * 100) / 100; // শেষ কিস্তিতে বাকি পয়সা
            $paidNow = round((float) $o->total - (float) $o->wallet_used - $due, 2);
            $rows = collect();
            for ($i = 1; $i <= $count; $i++) {
                $rows->push(DueInstalment::create([
                    'order_id' => $o->id, 'seq' => $i,
                    'due_date' => $everyDays === 30 ? $first->addMonthsNoOverflow($i - 1) : $first->addDays(($i - 1) * $everyDays),
                    'amount' => $i === $count ? round($due - $each * ($count - 1), 2) : $each,
                    'base_paid' => $paidNow, 'created_by' => $by?->id,
                ]));
            }

            return $rows;
        });
    }

    /**
     * কিস্তিগুলোর অবস্থা: paid | partial | overdue | due_today | upcoming, সাথে কতটা শোধ।
     *
     * @return array<int, array{i: DueInstalment, state: string, paid: float, left: float}>
     */
    public static function plan(Order $o): array
    {
        $list = $o->relationLoaded('dueInstalments') ? $o->dueInstalments->sortBy('seq')->values() : $o->dueInstalments()->orderBy('seq')->get();
        if ($list->isEmpty()) {
            return [];
        }
        $paidNow = round((float) $o->total - (float) $o->wallet_used - $o->posDue(), 2);
        $covered = max(0, $paidNow - (float) $list->first()->base_paid);
        $today = today();
        $out = [];
        foreach ($list as $i) {
            $amt = (float) $i->amount;
            $paid = round(max(0, min($amt, $covered)), 2);
            $covered = round($covered - $paid, 2);
            $left = round($amt - $paid, 2);
            $state = match (true) {
                $left <= 0.009 => 'paid',
                $i->due_date->lt($today) => 'overdue',
                $i->due_date->isSameDay($today) => 'due_today',
                $paid > 0 => 'partial',
                default => 'upcoming',
            };
            $out[] = ['i' => $i, 'state' => $state, 'paid' => $paid, 'left' => $left];
        }

        return $out;
    }

    /** কাস্টমারের পরের কিস্তি (শোধ হয়নি এমন প্রথমটা) — [তারিখ, বাকি, state] বা null */
    public static function nextInstalment(Customer $c): ?array
    {
        $next = null;
        foreach (static::billsOf($c, true) as $o) { // কিস্তি নেই এমন বিলের বাকি হিসাব করা লাগে না
            foreach (static::plan($o) as $p) {
                if ($p['state'] !== 'paid' && (! $next || $p['i']->due_date->lt($next['date']))) {
                    $next = ['date' => $p['i']->due_date, 'left' => $p['left'], 'state' => $p['state']];
                }
            }
        }

        return $next;
    }

    /** মেয়াদ পার হওয়া (বা আজকের) কিস্তি, বিল এখনো বাকি — আনুমানিক তালিকা (শোধের হিসাব plan() দিয়ে যাচাই) */
    public static function overdueInstalments(bool $includeToday = false): Collection
    {
        $orderIds = static::dueOrders()->pluck('orders.id');

        return DueInstalment::with('order')->whereIn('order_id', $orderIds)
            ->where('due_date', $includeToday ? '<=' : '<', today())->get()
            ->filter(function (DueInstalment $i) {
                $p = collect(static::plan($i->order))->first(fn ($x) => $x['i']->id === $i->id);

                return $p && $p['state'] !== 'paid';
            })->values();
    }

    // ---------------------------------------------------------------- আদায়

    public function collect(Customer $c, float $amount, string $method, ?string $reference, User $by): float
    {
        return app(PosService::class)->collectDue($c, $amount, $method, $reference, $by);
    }

    // ---------------------------------------------------------------- SMS রিমাইন্ডার

    public function message(Customer $c): string
    {
        $due = (float) PosService::customerDue($c);
        $next = static::nextInstalment($c);
        $nextText = $next ? 'Next instalment on '.$next['date']->format('d/m/Y').' (Tk '.\App\Services\Report\DashboardData::bdt($next['left']).'). ' : '';
        $tpl = (string) ($this->settings->get('due.reminder_message') ?: self::DEFAULT_MESSAGE);

        return trim(strtr($tpl, [
            '{name}' => (string) $c->name,
            '{shop}' => \App\Support\Brand::name(),
            '{due}' => \App\Services\Report\DashboardData::bdt($due),
            '{next}' => $nextText,
            '{phone}' => (string) $this->settings->get('general.phone'),
        ]));
    }

    /** কেন রিমাইন্ডার পাঠানো যাবে না; null = যাবে */
    public function cannotRemind(Customer $c): ?string
    {
        return match (true) {
            ! static::canSend() => 'SMS is sent from the main site only',
            $c->phone === PosService::WALK_IN_PHONE || ! preg_match('/^01\d{9}$/', (string) $c->phone) => 'No mobile number',
            DemoRecord::has($c) => 'Demo customer',
            PosService::customerDue($c) <= 0 => 'No due',
            default => null,
        };
    }

    public function remind(Customer $c, ?User $by = null, string $kind = 'manual'): void
    {
        if (($why = $this->cannotRemind($c)) !== null) {
            throw new RuntimeException($why);
        }
        SendDueReminder::dispatch($c->id, $kind, $by?->id);
    }

    public function lastReminder(Customer $c): ?NotificationLog
    {
        return NotificationLog::where('customer_id', $c->id)->where('template_key', self::TEMPLATE_KEY)->latest('id')->first();
    }

    private function int(string $key, int $default, int $min, int $max): int
    {
        $v = $this->settings->get($key);

        return $v === null || $v === '' ? $default : max($min, min($max, (int) $v));
    }

    public function overdueDays(): int
    {
        return $this->int('due.overdue_days', 30, 1, 365);
    }

    public function remindEvery(): int
    {
        return $this->int('due.remind_every', 7, 1, 90);
    }

    public function autoOn(): bool
    {
        return static::on() && static::canSend() && $this->settings->get('due.auto_remind') === '1';
    }

    /**
     * দৈনিক নিজে থেকে রিমাইন্ডার (due:remind): কিস্তির দিন এসেছে/পার হয়েছে, বা সবচেয়ে পুরনো বাকি X দিনের বেশি।
     * একই কাস্টমারকে "repeat every" দিনের মধ্যে আবার নয়। ফেরত: কয়টা queue-তে গেল।
     */
    public function runAuto(): int
    {
        if (! $this->autoOn()) {
            return 0;
        }
        $instalmentCustomers = static::overdueInstalments(includeToday: true)->pluck('order.customer_id');
        $oldCustomers = DB::query()->fromSub(static::perCustomer(), 'x')->where('oldest', '<', now()->subDays($this->overdueDays()))->pluck('customer_id');
        $ids = $instalmentCustomers->merge($oldCustomers)->unique()->values();
        $recent = NotificationLog::where('template_key', self::TEMPLATE_KEY)->where('created_at', '>=', now()->subDays($this->remindEvery()))
            ->whereIn('customer_id', $ids)->pluck('customer_id')->unique();
        $n = 0;
        foreach (Customer::whereIn('id', $ids->diff($recent))->where('is_blocked', false)->orderBy('id')->get() as $c) {
            if ($n >= self::MAX_AUTO_PER_DAY) {
                break;
            }
            if ($this->cannotRemind($c) === null) {
                SendDueReminder::dispatch($c->id, 'auto', null);
                $n++;
            }
        }

        return $n;
    }
}
