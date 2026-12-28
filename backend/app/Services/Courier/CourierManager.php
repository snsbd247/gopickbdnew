<?php

namespace App\Services\Courier;

use App\Support\BdLocations;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * কুরিয়ারে পাঠানো (শুধু স্টাফের বাটনে — মালিকের সিদ্ধান্ত: অটো-পোস্টিং নয়),
 * স্ট্যাটাস সিঙ্ক (webhook/polling), আর অর্ডারের স্ট্যাটাস আপডেট।
 */
class CourierManager
{
    /** এই স্ট্যাটাস থেকে কুরিয়ারে পাঠানো যায় */
    public const SENDABLE = [Order::CONFIRMED];

    public function __construct(private SettingsRepository $settings, private OrderStatusService $status) {}

    public function driver(string $courier): CourierDriver
    {
        return match ($courier) {
            'pathao' => app(PathaoDriver::class),
            'steadfast' => app(SteadfastDriver::class),
            'redx' => app(RedxDriver::class),
            'paperfly' => app(PaperflyDriver::class),
            'ecourier' => app(ECourierDriver::class),
            default => throw new InvalidArgumentException("Unknown courier [$courier]"),
        };
    }

    public function defaultCourier(): string
    {
        return $this->settings->get('courier.default', 'pathao');
    }

    /**
     * Create Shipment পপ-আপ আর bulk send-এর আগে-থেকে-পূরণ (v1.17.0):
     * অর্ডারে থাকলে সেটা → একই ফোন + একই ঠিকানার আগের অর্ডার → ঠিকানার লেখা থেকে আন্দাজ → একই ফোনের আগের অর্ডার।
     * Pathao চালু থাকলে জেলা/থানা/ঠিকানা থেকে Pathao city/zone মেলায় (না মিললে ফাঁকা — স্টাফ বাছবে)।
     *
     * @return array{district:?string, upazila:?string, area:?string, city_id:?int, zone_id:?int, area_id:?int}
     */
    public function locationDefaults(Order $order): array
    {
        $d = [
            'district' => $order->district ?: null, 'upazila' => $order->upazila ?: null, 'area' => $order->area ?: null,
            'city_id' => $order->pathao_city_id, 'zone_id' => $order->pathao_zone_id, 'area_id' => $order->pathao_area_id,
        ];
        if (! $d['district']) {
            $prev = Order::withoutGlobalScope('branch')->where('phone', $order->phone)->where('id', '!=', $order->id)
                ->whereNotNull('district')->where('district', '!=', '')->latest('id')->first();
            $same = $prev && BdLocations::norm((string) $prev->address) === BdLocations::norm((string) $order->address);
            $guess = BdLocations::guess($order->address);
            if ($same) {
                $d = ['district' => $prev->district, 'upazila' => $prev->upazila, 'area' => $prev->area,
                    'city_id' => $prev->pathao_city_id, 'zone_id' => $prev->pathao_zone_id, 'area_id' => $prev->pathao_area_id];
            } elseif ($guess['district']) {
                $d['district'] = $guess['district'];
                $d['upazila'] = $guess['upazila'];
            } elseif ($prev) {
                $d['district'] = $prev->district;
                $d['upazila'] = $prev->upazila;
            }
        }

        $pathao = app(PathaoDriver::class);
        if (! $d['city_id'] && $d['district'] && $pathao->configured()) {
            $d['city_id'] = rescue(fn () => $pathao->matchCity($d['district']), null, false);
            $d['zone_id'] = $d['city_id'] ? rescue(fn () => $pathao->matchZone($d['city_id'], $order->address, $d['upazila']), null, false) : null;
            $d['area_id'] = null;
        }

        return $d;
    }

    /** কুরিয়ারে পার্সেল এন্ট্রি → শিপমেন্ট → অর্ডার "shipped" → কাস্টমারকে ট্র্যাকিং মেসেজ */
    public function send(Order $order, string $courier, array $opts = [], ?User $by = null): Shipment
    {
        // একই অর্ডার দুই জায়গা থেকে একসাথে পাঠালে কুরিয়ারে দুটো পার্সেল হতো
        $lock = \Illuminate\Support\Facades\Cache::lock('courier-send-'.$order->id, 120);
        if (! $lock->get()) {
            throw new RuntimeException("Order {$order->order_no} is being sent right now. Reload the page in a moment.");
        }
        try {
            return $this->sendNow($order->refresh(), $courier, $opts, $by);
        } finally {
            $lock->release();
        }
    }

    private function sendNow(Order $order, string $courier, array $opts, ?User $by): Shipment
    {
        if (! in_array($courier, ['manual', Shipment::RIDER], true) && $order->isDemo()) {
            throw new RuntimeException("Order {$order->order_no} is demo data — not sent to a real courier.");
        }
        if (isset(Shipment::EXTRA[$courier]) && ! \App\Support\Modules::enabled('more_couriers')) {
            throw new RuntimeException(Shipment::label($courier).' is not turned on (module "More couriers").');
        }
        if (! in_array($order->status, self::SENDABLE, true)) {
            throw new RuntimeException("Order {$order->order_no} must be confirmed before sending to courier.");
        }
        if ($order->shipments()->where('is_final', false)->exists()) {
            throw new RuntimeException("Order {$order->order_no} is already with a courier.");
        }
        if ($miss = \App\Services\Serial\Serials::missing($order)) {
            throw new RuntimeException("Order {$order->order_no}: assign serial numbers first — {$miss}.");
        }
        if ($order->requires_advance && (float) $order->advance_paid < (float) $order->delivery_charge) {
            throw new RuntimeException("Order {$order->order_no}: delivery charge advance (bKash) is not paid yet.");
        }

        if ($courier === Shipment::RIDER) {
            // নিজের রাইডার (মডিউল riders) — বাইরের API নেই
            if (! \App\Services\Rider\Riders::on()) {
                throw new RuntimeException('Own delivery riders are turned off.');
            }
            $rider = \App\Services\Rider\Riders::riders()->firstWhere('id', (int) ($opts['rider_id'] ?? 0));
            if (! $rider) {
                throw new RuntimeException('Choose a rider.');
            }
            $r = ['consignment_id' => null, 'tracking_code' => null, 'tracking_url' => null, 'status' => 'assigned',
                'delivery_fee' => app(\App\Services\Rider\Riders::class)->fee()];
        } elseif ($courier === 'manual') {
            $r = [
                'consignment_id' => $opts['tracking_code'] ?? null,
                'tracking_code' => $opts['tracking_code'] ?? null,
                'tracking_url' => $opts['tracking_url'] ?? null,
                'status' => 'handed_over',
                'delivery_fee' => null,
            ];
        } else {
            $driver = $this->driver($courier);
            if (! $driver->configured()) {
                throw new RuntimeException(Shipment::label($courier).' API is not configured (Settings → Payment & messaging).');
            }
            // পপ-আপে বাছাই করা জেলা/থানা/এরিয়া অর্ডারে রাখা (Order Details-এ দেখায়, Steadfast-এর ঠিকানায় যায়)
            $names = array_filter(\Illuminate\Support\Arr::only($opts, ['district', 'upazila', 'area']), fn ($v) => $v !== null);
            if ($names) {
                $order->update(array_map(fn ($v) => trim((string) $v) === '' ? null : trim((string) $v), $names));
            }
            $r = $driver->create($order, $opts);
        }

        if ($courier === 'pathao' && ! empty($opts['city_id'])) {
            $order->update(['pathao_city_id' => $opts['city_id'], 'pathao_zone_id' => $opts['zone_id'] ?? null, 'pathao_area_id' => $opts['area_id'] ?? null]);
        }

        $shipment = $order->shipments()->create([
            'courier' => $courier,
            'courier_name' => $courier === 'manual' ? ($opts['courier_name'] ?? null) : null,
            'rider_id' => $courier === Shipment::RIDER ? (int) $opts['rider_id'] : null,
            'rider_note' => $courier === Shipment::RIDER && ! empty($opts['note']) ? mb_substr((string) $opts['note'], 0, 255) : null,
            'consignment_id' => $r['consignment_id'],
            'tracking_code' => $r['tracking_code'],
            'tracking_url' => $r['tracking_url'],
            'cod_amount' => $order->cod_amount,
            'delivery_fee' => $r['delivery_fee'],
            'courier_status' => $r['status'],
            'sent_by' => $by?->id,
            'sent_at' => now(),
        ]);

        $this->status->change($order->fresh(), Order::SHIPPED, 'Sent to '.$shipment->courierLabel().' — '.($shipment->tracking_code ?? '-'), $by);

        return $shipment;
    }

    /** একসাথে অনেক অর্ডার; যেগুলো পাঠানো গেল না সেগুলোর কারণ ফেরত দেয় */
    public function sendMany(iterable $orders, string $courier, ?User $by = null): array
    {
        $ok = [];
        $failed = [];
        foreach ($orders as $order) {
            try {
                $opts = [];
                if ($courier === 'pathao' && ! ($order->pathao_city_id && $order->pathao_zone_id)) {
                    $loc = $this->locationDefaults($order);
                    if (! $loc['city_id'] || ! $loc['zone_id']) {
                        throw new RuntimeException("{$order->order_no}: choose District / Thana (send one by one)");
                    }
                    $opts = ['city_id' => $loc['city_id'], 'zone_id' => $loc['zone_id'], 'area_id' => $loc['area_id'], 'district' => $loc['district'], 'upazila' => $loc['upazila']];
                } elseif (isset(Shipment::EXTRA[$courier]) && ! ($order->district && $order->upazila)) {
                    // RedX/Paperfly/eCourier: জেলা/থানা লাগে — আগের অর্ডার বা ঠিকানা থেকে আন্দাজ
                    $loc = $this->locationDefaults($order);
                    if (! $loc['district'] || ! $loc['upazila']) {
                        throw new RuntimeException("{$order->order_no}: choose District / Thana (send one by one)");
                    }
                    $opts = ['district' => $loc['district'], 'upazila' => $loc['upazila'], 'area' => $loc['area'] ?? ''];
                }
                $ok[] = $this->send($order, $courier, $opts, $by)->order_id;
            } catch (Throwable $e) {
                $failed[$order->order_no] = $e->getMessage();
            }
        }

        return ['ok' => $ok, 'failed' => $failed];
    }

    /** কুরিয়ারের নতুন স্ট্যাটাস প্রয়োগ (webhook বা polling থেকে) */
    public function apply(Shipment $shipment, string $raw, string $source = 'courier_webhook'): void
    {
        $shipment->update(['courier_status' => $raw, 'last_synced_at' => now()]);
        if (in_array($shipment->courier, ['manual', Shipment::RIDER], true)) {
            return;
        }

        $to = $this->driver($shipment->courier)->mapStatus($raw);
        if (! $to) {
            return;
        }

        $order = $shipment->order()->first();
        if ($order->canTransitionTo($to)) {
            $this->status->change($order, $to, Shipment::label($shipment->courier).' status: '.$raw, null, $source);
        }
        if (in_array($to, [Order::DELIVERED, Order::PARTIAL_DELIVERED, Order::RETURNED], true)) {
            $shipment->update(['is_final' => true]);
        }
    }

    /** webhook নেই এমন ক্ষেত্রে (Pathao) — নির্দিষ্ট সময় পরপর স্ট্যাটাস টেনে আনা */
    public function syncPending(int $staleMinutes = 25): int
    {
        $n = 0;
        Shipment::where('is_final', false)->whereIn('courier', Shipment::API_COURIERS)
            ->whereNotIn('order_id', \App\Models\DemoRecord::idsOf(Order::class) ?: [0]) // ডেমো শিপমেন্ট আসল কুরিয়ারে চেক হয় না
            ->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinutes($staleMinutes)))
            ->limit(100)->get()
            ->each(function (Shipment $s) use (&$n) {
                try {
                    if ($raw = $this->driver($s->courier)->status($s)) {
                        $this->apply($s, $raw, 'system');
                        $n++;
                    } else {
                        $s->update(['last_synced_at' => now()]);
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            });

        return $n;
    }
}
