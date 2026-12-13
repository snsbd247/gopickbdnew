<?php

namespace App\Services\Fraud;

use App\Models\Customer;
use App\Models\FraudCheck;
use App\Models\Order;
use App\Services\Courier\PathaoDriver;
use App\Services\Courier\SteadfastDriver;
use App\Services\Order\OrderStatusService;
use App\Services\Payment\BkashClient;
use App\Services\Settings\SettingsRepository;
use Throwable;

/**
 * ফ্রড চেক (মালিকের সিদ্ধান্ত: শুধু কুরিয়ারের অফিসিয়াল ডাটা + নিজস্ব হিস্ট্রি)।
 *  - Pathao: মার্চেন্ট API-র কাস্টমার সাকসেস রেট
 *  - internal: এই সাইটের আগের অর্ডার (Steadfast-এ পাঠানো সহ) — ডেলিভারড বনাম রিটার্ন
 *  - Steadfast: মার্চেন্ট API-র /fraud_check/score (সব মার্চেন্টের ডেলিভারি/ক্যান্সেল) — মালিকের নির্দেশ 2026-12-11
 * ফলাফল ২৪ ঘণ্টা ক্যাশ। একটা সোর্স ব্যর্থ হলেও বাকিগুলো দিয়ে ফলাফল।
 */
class FraudCheckService
{
    public function __construct(
        private SettingsRepository $settings,
        private PathaoDriver $pathao,
        private SteadfastDriver $steadfast,
    ) {}

    public function enabled(): bool
    {
        return $this->settings->get('fraud.enabled') === null || (bool) $this->settings->get('fraud.enabled');
    }

    public function threshold(): float
    {
        return (float) $this->settings->get('fraud.threshold', 50);
    }

    /** এর কম পার্সেলের হিস্ট্রিতে "risky" ধরা হবে না (একটা রিটার্নেই ঝুঁকিপূর্ণ নয়) */
    public function minParcels(): int
    {
        return (int) $this->settings->get('fraud.min_parcels', 3);
    }

    public function check(string $phone, bool $force = false, ?int $userId = null, ?int $excludeOrderId = null): FraudCheck
    {
        if (! $force) {
            $cached = FraudCheck::where('phone', $phone)->where('expires_at', '>', now())->latest('id')->first();
            if ($cached) {
                return $cached;
            }
        }

        $breakdown = [];
        $sourcesOk = [];

        $breakdown['internal'] = $this->internal($phone, $excludeOrderId);
        $sourcesOk['internal'] = true;

        foreach (['pathao' => $this->pathao, 'steadfast' => $this->steadfast] as $name => $driver) {
            if (! $driver->configured()) {
                continue;
            }
            try {
                $r = $driver->customerSuccess($phone);
                $sourcesOk[$name] = $r !== null;
                if ($r) {
                    $breakdown[$name] = $r;
                }
            } catch (Throwable $e) {
                $sourcesOk[$name] = false;
                report($e);
            }
        }

        $total = array_sum(array_column($breakdown, 'total'));
        $delivered = array_sum(array_column($breakdown, 'delivered'));
        $returned = array_sum(array_column($breakdown, 'returned'));
        $decided = $delivered + $returned;
        $ratio = $decided > 0 ? round($delivered / $decided * 100, 2) : null;

        [$score, $level] = $this->score($ratio, $decided, $phone);
        // সংখ্যা কোথাও নেই, কিন্তু কুরিয়ারের রেটিং ঝুঁকির কথা বলে → caution (শুধু রেটিং দিয়ে On hold নয়)
        if ($decided === 0 && $level === 'new' && collect($breakdown)->contains(fn ($b) => self::riskyRating($b['rating'] ?? null))) {
            [$score, $level] = [60, 'caution'];
        }

        $check = FraudCheck::create([
            'phone' => $phone,
            'total_parcels' => $total,
            'delivered' => $delivered,
            'returned' => $returned,
            'success_ratio' => $ratio,
            'breakdown' => $breakdown,
            'sources_ok' => $sourcesOk,
            'risk_score' => $score,
            'risk_level' => $level,
            'checked_by' => $userId,
            'expires_at' => now()->addHours((int) $this->settings->get('fraud.cache_hours', 24)),
        ]);

        Customer::where('phone', $phone)->update(['last_risk_score' => $score, 'last_risk_level' => $level]);

        return $check;
    }

    /** @return array{0:int, 1:string} ঝুঁকি ০–১০০ আর লেভেল */
    private function score(?float $ratio, int $decided, string $phone): array
    {
        $blocked = Customer::where('phone', $phone)->where('is_blocked', true)->exists();
        if ($blocked) {
            return [100, 'risky'];
        }
        if ($ratio === null || $decided === 0) {
            return [30, 'new'];
        }

        $score = (int) round(100 - $ratio);
        $level = match (true) {
            $ratio >= 80 => 'safe',
            $ratio >= $this->threshold() || $decided < $this->minParcels() => 'caution',
            default => 'risky',
        };

        return [max(0, min(100, $score)), $level];
    }

    /** Pathao-র customer_rating ঝুঁকির কথা বলে কি না (risky/fraud/bad) */
    public static function riskyRating(?string $rating): bool
    {
        return $rating !== null && (bool) preg_match('/risk|fraud|bad|poor/i', $rating);
    }

    private function internal(string $phone, ?int $excludeOrderId): array
    {
        $q = Order::withoutGlobalScope('branch')->where('phone', $phone)->when($excludeOrderId, fn ($q) => $q->whereKeyNot($excludeOrderId));
        $delivered = (clone $q)->whereIn('status', [Order::DELIVERED, Order::PARTIAL_DELIVERED])->count();
        $returned = (clone $q)->where('status', Order::RETURNED)->count();

        return ['total' => (clone $q)->count(), 'delivered' => $delivered, 'returned' => $returned];
    }

    /** শুধু তথ্য: চেক (ক্যাশ থাকলে API ছাড়া) + অর্ডারে লাগানো — On hold/অগ্রিমের মতো অ্যাকশন নয় (পুরনো অর্ডার দেখার সময়) */
    public function attach(Order $order): FraudCheck
    {
        $check = $this->check($order->phone, false, null, $order->id);
        $order->update(['fraud_check_id' => $check->id, 'risk_score' => $check->risk_score, 'risk_level' => $check->risk_level]);

        return $check;
    }

    /** ২৪ ঘণ্টার ক্যাশে থাকা ফলাফল (বাইরের API কল ছাড়া) */
    public function cached(string $phone): ?FraudCheck
    {
        return FraudCheck::where('phone', $phone)->where('expires_at', '>', now())->latest('id')->first();
    }

    /**
     * নতুন অর্ডারে চেক + অটো অ্যাকশন (ডিফল্ট: <৫০% হলে on_hold + ডেলিভারি চার্জ অগ্রিম)।
     */
    public function checkOrder(Order $order): FraudCheck
    {
        $check = $this->check($order->phone, false, null, $order->id);
        $order->update(['fraud_check_id' => $check->id, 'risk_score' => $check->risk_score, 'risk_level' => $check->risk_level]);

        if ($check->risk_level !== 'risky' || ! $this->enabled()) {
            return $check;
        }

        $note = sprintf('Fraud check: %s%% success (%d delivered / %d returned)', $check->success_ratio ?? '-', $check->delivered, $check->returned);

        if ($this->settings->get('fraud.action_advance') === null || (bool) $this->settings->get('fraud.action_advance')) {
            if ($order->payment_method === 'cod' && app(BkashClient::class)->enabled() && (float) $order->delivery_charge > 0) {
                $order->update(['requires_advance' => true]);
            }
        }
        if (($this->settings->get('fraud.action_hold') === null || (bool) $this->settings->get('fraud.action_hold')) && $order->fresh()->canTransitionTo(Order::ON_HOLD)) {
            app(OrderStatusService::class)->change($order->fresh(), Order::ON_HOLD, $note, null, 'system');
        } else {
            $order->histories()->create(['from_status' => $order->status, 'to_status' => $order->status, 'note' => $note, 'source' => 'system']);
        }

        return $check;
    }
}
