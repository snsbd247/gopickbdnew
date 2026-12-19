<?php

namespace App\Services\AutoCall;

use App\Jobs\PlaceAutoCall;
use App\Models\AutoCall;
use App\Models\Order;
use App\Models\OrderCall;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * অর্ডার কনফার্মেশনের অটো কল (plan.md §৯.ক, মালিক 2026-12-19)।
 *
 * নতুন COD অর্ডার → কয়েক মিনিট পরে কল → কাস্টমার ১ = Confirmed, ২ = বাতিল চান (স্টাফ বাতিল করেন),
 * ৩ = কল ব্যাক; না ধরলে আবার (মোট ১ + retries বার)। চুপ থাকার সময়ে কল নয়।
 * কল চালু থাকে শুধু Platform owner মডিউল দিলে আর দোকান নিজে চালু করলে।
 */
class AutoCallService
{
    public const MODULE = 'auto_call';

    /** কল সার্ভিস: নতুন সার্ভিস = VoiceCaller ড্রাইভার + এখানে নাম + driver()-এ */
    public const PROVIDERS = ['test' => 'Test mode (no real calls)', 'epbx' => 'ePBX (epbx.bd)'];

    public const DEFAULT_MESSAGE = 'আসসালামু আলাইকুম। {shop} থেকে বলছি। আপনি {products} অর্ডার করেছেন, মোট {total} টাকা। '
        .'অর্ডার কনফার্ম করতে ১ চাপুন। বাতিল করতে ২ চাপুন। আমাদের সাথে কথা বলতে ৩ চাপুন।';

    /** কল শুরুর পর এতক্ষণে ফল না এলে "No answer" ধরা হয় */
    public const RESULT_TIMEOUT_MINUTES = 15;

    public function __construct(private SettingsRepository $settings) {}

    public function on(): bool
    {
        return Modules::enabled(self::MODULE) && $this->settings->get('autocall.enabled') === '1' && ! \App\Sync\Node::isLocal();
    }

    public function provider(): string
    {
        $p = (string) $this->settings->get('autocall.provider', 'test');

        return isset(self::PROVIDERS[$p]) ? $p : 'test';
    }

    public function testMode(): bool
    {
        return $this->provider() === 'test';
    }

    public function driver(): VoiceCaller
    {
        return match ($this->provider()) {
            'epbx' => app(EpbxVoiceCaller::class),
            default => app(TestVoiceCaller::class),
        };
    }

    private function int(string $key, int $default, int $min, int $max): int
    {
        $v = $this->settings->get($key);

        return $v === null || $v === '' ? $default : max($min, min($max, (int) $v));
    }

    public function delayMinutes(): int
    {
        return $this->int('autocall.delay', 5, 0, 240);
    }

    public function retries(): int
    {
        return $this->int('autocall.retries', 2, 0, 5);
    }

    public function retryGapMinutes(): int
    {
        return $this->int('autocall.retry_gap', 30, 5, 600);
    }

    public function dailyLimit(): int
    {
        return $this->int('autocall.daily_limit', 200, 1, 100000);
    }

    /** কল না দেওয়ার কারণ; null = কল দেওয়া যায় */
    public function skipReason(Order $o): ?string
    {
        return match (true) {
            $o->status !== Order::PENDING => 'Order is '.(Order::STATUSES[$o->status] ?? $o->status),
            $o->payment_method !== 'cod' => 'Not a cash on delivery order',
            (float) $o->advance_paid > 0 => 'Paid in advance',
            $o->created_by !== null => 'Made by staff',
            ! in_array($o->source, [Order::SOURCE_WEBSITE, Order::SOURCE_LANDING], true) => 'Not a website order',
            ! $o->phone => 'No phone number',
            (bool) $o->customer?->is_blocked => 'Customer is blocked',
            $o->isDemo() => 'Demo order',
            // শাখার নিজের কম্পিউটার থাকলে অর্ডার সেখানেই বদলায় (offline sync) — মূল সাইট থেকে নয়
            $o->branch_id !== null && isset(\App\Sync\Capture::deviceBranches()[$o->branch_id]) => 'Branch works on its own computer',
            $o->calls()->whereNotNull('staff_id')->exists() => 'Staff already called',
            default => null,
        };
    }

    /** নতুন অর্ডারে প্রথম কলের সময় ঠিক করা (OrderService::place থেকে) */
    public function schedule(Order $o): ?AutoCall
    {
        if (! $this->on() || $this->skipReason($o) !== null || AutoCall::where('order_id', $o->id)->exists()) {
            return null;
        }

        return AutoCall::create([
            'order_id' => $o->id, 'attempt' => 1, 'status' => AutoCall::QUEUED, 'provider' => $this->provider(),
            'scheduled_at' => $this->allowedFrom(now()->addMinutes($this->delayMinutes())),
        ]);
    }

    /** চুপ থাকার সময়ে পড়লে চুপের শেষে (ডিফল্ট রাত ৯টা – সকাল ৯টা) */
    public function allowedFrom(CarbonInterface $t): Carbon
    {
        $t = Carbon::instance($t);
        $from = (string) ($this->settings->get('autocall.quiet_from') ?: '21:00');
        $to = (string) ($this->settings->get('autocall.quiet_to') ?: '09:00');
        if (! preg_match('/^\d{1,2}:\d{2}/', $from) || ! preg_match('/^\d{1,2}:\d{2}/', $to) || substr($from, 0, 5) === substr($to, 0, 5)) {
            return $t;
        }
        $hm = $t->format('H:i');
        $from = substr(str_pad($from, 5, '0', STR_PAD_LEFT), 0, 5);
        $to = substr(str_pad($to, 5, '0', STR_PAD_LEFT), 0, 5);
        $quiet = $from < $to ? ($hm >= $from && $hm < $to) : ($hm >= $from || $hm < $to);
        if (! $quiet) {
            return $t;
        }
        [$h, $m] = array_map('intval', explode(':', $to));
        $end = $t->copy()->setTime($h, $m);

        return $end->lte($t) ? $end->addDay() : $end;
    }

    /** কাস্টমার যা শুনবেন */
    public function message(Order $o): string
    {
        $o->loadMissing('items');
        $products = $o->items->map(fn ($i) => $i->product_name.' '.\App\Support\Qty::label($i->qty, $i->unit).($i->unit && $i->unit !== 'pcs' ? '' : 'টা'))->implode(', ');
        $tpl = (string) ($this->settings->get('autocall.message') ?: self::DEFAULT_MESSAGE);

        return strtr($tpl, [
            '{shop}' => \App\Support\Brand::name(),
            '{name}' => (string) $o->name,
            '{order_no}' => (string) $o->order_no,
            '{products}' => $products,
            '{total}' => \App\Services\Report\DashboardData::bdt((float) $o->total),
        ]);
    }

    public function todayCount(): int
    {
        return AutoCall::whereNotNull('called_at')->where('called_at', '>=', today())->count();
    }

    public function monthCount(): int
    {
        return AutoCall::whereNotNull('called_at')->where('called_at', '>=', now()->startOfMonth())->count();
    }

    /** সময় হওয়া কলগুলো queue-তে (প্রতি মিনিটে autocall:run) */
    public function runDue(): int
    {
        if (! $this->on()) {
            return 0;
        }
        $left = $this->dailyLimit() - $this->todayCount();
        $n = 0;
        $due = AutoCall::with('order.customer')->where('status', AutoCall::QUEUED)->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->limit(50)->get();
        foreach ($due as $c) {
            if (! $c->order || ($why = $this->skipReason($c->order)) !== null) {
                $c->update(['status' => AutoCall::SKIPPED, 'note' => $c->order ? $why : 'Order deleted', 'finished_at' => now()]);

                continue;
            }
            $start = $this->allowedFrom(now());
            if ($start->gt(now())) { // চুপের সময় শুরু হয়ে গেছে
                $c->update(['scheduled_at' => $start]);

                continue;
            }
            if ($left <= 0) { // দিনের সীমা শেষ — কাল চুপের শেষে
                $c->update(['scheduled_at' => $this->allowedFrom(today()->addDay()->setTime(0, 0)), 'note' => 'Daily call limit reached']);

                continue;
            }
            // একসাথে দুইবার যেন না যায়: queued → calling শুধু একবার
            if (AutoCall::whereKey($c->id)->where('status', AutoCall::QUEUED)->update(['status' => AutoCall::CALLING, 'called_at' => now()]) !== 1) {
                continue;
            }
            PlaceAutoCall::dispatch($c->id);
            $left--;
            $n++;
        }

        return $n;
    }

    /** কল সার্ভিসকে কল করতে বলা (queue job থেকে) */
    public function place(AutoCall $c): void
    {
        if ($c->status !== AutoCall::CALLING || $c->provider_ref) {
            return;
        }
        $order = $c->order;
        $message = $this->message($order);
        try {
            $r = $this->driver()->call($order->phone, $message, (string) $c->id);
        } catch (Throwable $e) {
            report($e);
            $r = ['ok' => false, 'ref' => null, 'error' => $e->getMessage()];
        }
        $c->update(['message' => $message, 'provider' => $this->provider(), 'provider_ref' => $r['ref'] ?? null,
            'note' => $r['ok'] ? null : mb_substr((string) ($r['error'] ?? 'Call failed'), 0, 250)]);
        if (! $r['ok']) {
            $this->result($c, 'failed');
        }
    }

    /** ফল না আসা কল (সার্ভিস webhook পাঠায়নি) → "No answer" (টেস্ট মোডে নয়: সেখানে নিজে চাপতে হয়) */
    public function expireStale(): int
    {
        $n = 0;
        AutoCall::where('status', AutoCall::CALLING)->whereNotNull('provider_ref')->where('provider', '!=', 'test')
            ->where('called_at', '<', now()->subMinutes(self::RESULT_TIMEOUT_MINUTES))->get()
            ->each(function (AutoCall $c) use (&$n) {
                $this->result($c, 'no_answer');
                $n++;
            });

        return $n;
    }

    /**
     * কলের ফল। $outcome: answered|no_answer|busy|failed; $digit: কাস্টমার যা চেপেছেন।
     * একই কলের ফল দুইবার এলে দ্বিতীয়টা কিছু করে না।
     */
    public function result(AutoCall $c, string $outcome, ?string $digit = null): void
    {
        $digit = $digit !== null ? substr(preg_replace('/\D/', '', $digit), 0, 1) : null;
        $final = match (true) {
            $digit === '1' => 'confirmed',
            $digit === '2' => 'cancel',
            $digit === '3' => 'callback',
            $outcome === 'busy' => 'busy',
            $outcome === 'failed' => 'failed',
            default => 'no_answer', // ধরেছেন কিন্তু কিছু চাপেননি = না ধরার মতো
        };

        $done = DB::transaction(function () use ($c, $final, $digit) {
            $fresh = AutoCall::whereKey($c->id)->lockForUpdate()->first();
            if (! $fresh || ! in_array($fresh->status, [AutoCall::CALLING, AutoCall::QUEUED], true)) {
                return false;
            }
            $fresh->update(['status' => $final === 'failed' && $fresh->provider_ref === null ? AutoCall::FAILED : AutoCall::DONE,
                'outcome' => $final, 'digit' => $digit ?: null, 'finished_at' => now()]);

            return true;
        });
        if (! $done) {
            return;
        }
        $c->refresh();
        $order = $c->order()->first();
        if (! $order) {
            return;
        }

        $log = fn (string $result, string $note) => OrderCall::create(['order_id' => $order->id, 'staff_id' => null, 'result' => $result, 'note' => $note]);

        switch ($final) {
            case 'confirmed':
                $log('confirmed', 'Auto call: customer pressed 1 (confirm)');
                if ($order->status === Order::PENDING) {
                    rescue(fn () => app(OrderStatusService::class)->change($order, Order::CONFIRMED, 'Customer confirmed on the auto call (pressed 1)', null, 'system'), report: true);
                }
                break;
            case 'cancel':
                $log('cancelled', 'Auto call: customer pressed 2 (wants to cancel) — please cancel the order');
                break;
            case 'callback':
                $log('callback', 'Auto call: customer pressed 3 (wants to talk)');
                break;
            default:
                if ($c->attempt <= $this->retries() && $order->status === Order::PENDING) {
                    AutoCall::create([
                        'order_id' => $order->id, 'attempt' => $c->attempt + 1, 'status' => AutoCall::QUEUED, 'provider' => $this->provider(),
                        'scheduled_at' => $this->allowedFrom(now()->addMinutes($this->retryGapMinutes())),
                    ]);
                } else {
                    $log($final === 'busy' ? 'busy' : 'no_answer', 'Auto call: '.($final === 'failed' ? 'could not call' : 'no answer').' after '.$c->attempt.' '.($c->attempt > 1 ? 'tries' : 'try'));
                }
        }
    }

    /** তালিকা/অর্ডার পাতার জন্য: সর্বশেষ চেষ্টা */
    public static function latestFor(Order $o): ?AutoCall
    {
        return $o->relationLoaded('latestAutoCall') ? $o->latestAutoCall : $o->latestAutoCall()->first();
    }
}
