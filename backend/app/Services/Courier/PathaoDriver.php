<?php

namespace App\Services\Courier;

use App\Models\CourierLog;
use App\Models\Order;
use App\Models\PathaoLocation;
use App\Models\Shipment;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pathao Courier Merchant API (OAuth2 password grant, /aladdin/api/v1/...)।
 * মালিকের সিদ্ধান্ত: ডিফল্ট কুরিয়ার।
 * ⚠️ লাইভের আগে Pathao Developers portal-এর অফিসিয়াল ডকুমেন্টেশন দেখে এন্ডপয়েন্ট/ফিল্ড যাচাই করতে হবে।
 */
class PathaoDriver implements CourierDriver
{
    public const BASE = ['sandbox' => 'https://courier-api-sandbox.pathao.com', 'live' => 'https://api-hermes.pathao.com'];

    public function __construct(private SettingsRepository $settings) {}

    public function configured(): bool
    {
        foreach (['client_id', 'client_secret', 'username', 'password', 'store_id'] as $k) {
            if (! $this->settings->get('courier.pathao.'.$k)) {
                return false;
            }
        }

        return true;
    }

    private function base(): string
    {
        return self::BASE[$this->settings->get('courier.pathao.mode') === 'live' ? 'live' : 'sandbox'];
    }

    public function token(): string
    {
        $key = 'pathao.token.'.md5($this->base().$this->settings->get('courier.pathao.client_id'));

        // টোকেন cache টেবিলে encrypted থাকে
        return \Illuminate\Support\Facades\Crypt::decryptString(Cache::remember($key.'.enc', now()->addHours(12), function () {
            $body = [
                'client_id' => $this->settings->get('courier.pathao.client_id'),
                'client_secret' => $this->settings->get('courier.pathao.client_secret'),
                'username' => $this->settings->get('courier.pathao.username'),
                'password' => $this->settings->get('courier.pathao.password'),
                'grant_type' => 'password',
            ];
            $res = Http::acceptJson()->timeout(20)->post($this->base().'/aladdin/api/v1/issue-token', $body);
            CourierLog::record('pathao', 'token', ['client_id' => $body['client_id']], $res);
            $token = $res->json('access_token');
            if (! $token) {
                throw new RuntimeException('Pathao token failed: '.($res->json('message') ?? 'HTTP '.$res->status()));
            }

            return \Illuminate\Support\Facades\Crypt::encryptString($token);
        }));
    }

    private function http()
    {
        return Http::acceptJson()->timeout(25)->withToken($this->token());
    }

    public function create(Order $order, array $opts): array
    {
        $body = array_filter([
            'store_id' => (int) $this->settings->get('courier.pathao.store_id'),
            'merchant_order_id' => $order->order_no,
            'recipient_name' => $order->name,
            'recipient_phone' => $order->phone,
            'recipient_address' => mb_substr($order->address, 0, 220),
            'recipient_city' => $opts['city_id'] ?? $order->pathao_city_id,
            'recipient_zone' => $opts['zone_id'] ?? $order->pathao_zone_id,
            'recipient_area' => $opts['area_id'] ?? $order->pathao_area_id,
            'delivery_type' => 48,          // নরমাল ডেলিভারি
            'item_type' => 2,               // পার্সেল
            'special_instruction' => $opts['note'] ?? $order->customer_note,
            'item_quantity' => (int) $order->items()->sum('qty'),
            'item_weight' => (float) ($opts['weight'] ?? 0.5),
            'amount_to_collect' => (int) round((float) $order->cod_amount),
            'item_description' => mb_substr($order->items()->pluck('product_name')->implode(', '), 0, 200),
        ], fn ($v) => $v !== null && $v !== '');

        $res = $this->http()->post($this->base().'/aladdin/api/v1/orders', $body);
        CourierLog::record('pathao', 'create', $body, $res, $order->id);

        $cid = $res->json('data.consignment_id');
        if (! $res->successful() || ! $cid) {
            throw new RuntimeException('Pathao: '.($res->json('message') ?? 'HTTP '.$res->status()).($res->json('errors') ? ' '.json_encode($res->json('errors')) : ''));
        }

        return [
            'consignment_id' => (string) $cid,
            'tracking_code' => (string) $cid,
            'tracking_url' => 'https://merchant.pathao.com/tracking?consignment_id='.$cid.'&phone='.$order->phone,
            'status' => $res->json('data.order_status') ?? 'Pending',
            'delivery_fee' => $res->json('data.delivery_fee') !== null ? (float) $res->json('data.delivery_fee') : null,
        ];
    }

    public function status(Shipment $shipment): ?string
    {
        $res = $this->http()->get($this->base().'/aladdin/api/v1/orders/'.$shipment->consignment_id.'/info');
        CourierLog::record('pathao', 'status', ['cid' => $shipment->consignment_id], $res, $shipment->order_id, $shipment->id);

        return $res->successful() ? ($res->json('data.order_status_slug') ?? $res->json('data.order_status')) : null;
    }

    public function mapStatus(string $raw): ?string
    {
        return match (strtolower(str_replace([' ', '-'], '_', $raw))) {
            'delivered' => Order::DELIVERED,
            'partial_delivery', 'partial_delivered' => Order::PARTIAL_DELIVERED,
            'return', 'returned', 'paid_return' => Order::RETURNED,
            // পার্সেল তোলা হয়েছে → পথে (Pending/Pickup-এর ধাপগুলো Shipped-ই থাকে)
            'picked', 'at_the_sorting_hub', 'in_transit', 'received_at_last_mile_hub', 'assigned_for_delivery' => Order::PROCESSING,
            default => null,
        };
    }

    /** কাস্টমারের ডেলিভারি সাকসেস (ফ্রড চেক) — Pathao মার্চেন্ট API */
    public function customerSuccess(string $phone): ?array
    {
        $res = $this->http()->post($this->base().'/aladdin/api/v1/user/success', ['phone' => $phone]);
        CourierLog::record('pathao', 'fraud', ['phone' => $phone], $res);
        if (! $res->successful()) {
            return null;
        }
        $c = $res->json('data.customer') ?? $res->json('data') ?? [];

        $total = (int) ($c['total_delivery'] ?? 0);
        $ok = (int) ($c['successful_delivery'] ?? 0);
        // v2 (2026-12): show_count=false হলে সংখ্যা দেয় না, শুধু customer_rating (যেমন "excellent_customer")
        $rating = $res->json('data.customer_rating') ?? ($c['customer_rating'] ?? null);

        return ['total' => $total, 'delivered' => $ok, 'returned' => max(0, $total - $ok)] + ($rating ? ['rating' => (string) $rating] : []);
    }

    /** শহর → জোন → এলাকা (DB ক্যাশ; না থাকলে API থেকে এনে রাখে) */
    /** Pathao-র পুরনো বানান (আমাদের তালিকা নতুন সরকারি বানানে) */
    private const CITY_ALIASES = [
        'chattogram' => 'chittagong', 'cumilla' => 'comilla', 'barishal' => 'barisal', 'jashore' => 'jessore',
        'bogura' => 'bogra', 'chapainababganj' => 'chapainawabganj', 'jhalokati' => 'jhalakathi',
        'moulvibazar' => 'maulvibazar', 'netrakona' => 'netrokona', 'khagrachhari' => 'khagrachari', 'brahmanbaria' => 'bbaria',
    ];

    /** জেলার নাম (ইংরেজি/বাংলা) → Pathao city_id */
    public function matchCity(?string $district): ?int
    {
        $d = \App\Support\BdLocations::district($district);
        $names = array_unique(array_filter(array_map(fn ($x) => \App\Support\BdLocations::norm((string) $x), [$district, $d['en'] ?? null])));
        if (! $names) {
            return null;
        }
        $cities = $this->locations('city');
        foreach ($names as $x) {
            foreach ($cities as $id => $name) {
                $n = \App\Support\BdLocations::norm($name);
                if ($n === $x || $n === (self::CITY_ALIASES[$x] ?? null)) {
                    return (int) $id;
                }
            }
        }
        foreach ($names as $x) {
            foreach ($cities as $id => $name) {
                if (strlen($x) >= 5 && levenshtein(\App\Support\BdLocations::norm($name), $x) <= 2) {
                    return (int) $id;
                }
            }
        }

        return null;
    }

    /** ঠিকানায় Pathao-র zone-এর নাম থাকলে সেটা (লম্বা নাম আগে), না হলে থানার নাম দিয়ে */
    public function matchZone(int $cityId, ?string $address, ?string $upazila): ?int
    {
        $zones = $this->locations('zone', $cityId);
        if ($best = \App\Support\BdLocations::bestMatch($address, $zones)) {
            return (int) $best;
        }
        $u = \App\Support\BdLocations::norm((string) $upazila);
        if ($u === '') {
            return null;
        }
        foreach ($zones as $id => $name) {
            $n = \App\Support\BdLocations::norm($name);
            if ($n === $u || (strlen($u) >= 4 && str_starts_with($n, $u))) {
                return (int) $id;
            }
        }

        return null;
    }

    public function locations(string $type, ?int $parent = null): array
    {
        $q = PathaoLocation::where('type', $type)->when($parent, fn ($q) => $q->where('parent_pathao_id', $parent));
        if (! $q->clone()->exists() && $this->configured()) {
            $path = match ($type) {
                'city' => '/aladdin/api/v1/city-list',
                'zone' => '/aladdin/api/v1/cities/'.$parent.'/zone-list',
                default => '/aladdin/api/v1/zones/'.$parent.'/area-list',
            };
            $res = $this->http()->get($this->base().$path);
            $idKey = ['city' => 'city_id', 'zone' => 'zone_id', 'area' => 'area_id'][$type];
            $nameKey = ['city' => 'city_name', 'zone' => 'zone_name', 'area' => 'area_name'][$type];
            foreach ((array) $res->json('data.data', []) as $row) {
                PathaoLocation::updateOrCreate(['type' => $type, 'pathao_id' => $row[$idKey]], ['parent_pathao_id' => $parent, 'name' => $row[$nameKey]]);
            }
        }

        return $q->orderBy('name')->pluck('name', 'pathao_id')->all();
    }
}
