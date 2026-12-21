<?php

namespace App\Services\Courier;

use App\Models\CourierLog;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Settings\SettingsRepository;
use App\Support\BdLocations;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Paperfly Merchant API (মডিউল more_couriers, v1.34.0)। Basic auth (username/password) + হেডার `paperflykey`।
 * জেলা/থানার নাম লাগে (আমাদের তালিকা থেকে বাছাই)। স্ট্যাটাস: polling (Paperfly-র webhook নেই)।
 * Paperfly-র আলাদা টেস্ট সার্ভার নেই — demo অর্ডার কখনো পাঠানো হয় না (CourierManager)।
 * ⚠️ লাইভের আগে Paperfly-র দেয়া অফিসিয়াল API ডকুমেন্ট দেখে URL/ফিল্ড যাচাই করতে হবে।
 */
class PaperflyDriver implements CourierDriver
{
    public const BASE = 'https://api.paperfly.com.bd';

    public function __construct(private SettingsRepository $settings) {}

    public function configured(): bool
    {
        return (bool) ($this->settings->get('courier.paperfly.username') && $this->settings->get('courier.paperfly.password') && $this->settings->get('courier.paperfly.key'));
    }

    private function http()
    {
        return Http::acceptJson()->asJson()->timeout(25)
            ->withBasicAuth((string) $this->settings->get('courier.paperfly.username'), (string) $this->settings->get('courier.paperfly.password'))
            ->withHeaders(['paperflykey' => (string) $this->settings->get('courier.paperfly.key')]);
    }

    public function create(Order $order, array $opts): array
    {
        if (! $order->district || ! $order->upazila) {
            throw new RuntimeException("Paperfly: choose District / Thana for {$order->order_no} (send one by one).");
        }
        $s = $this->settings;
        $body = [
            'merOrderRef' => $order->order_no,
            'pickMerchantName' => (string) $s->get('general.site_name'),
            'pickMerchantAddress' => (string) $s->get('courier.paperfly.pickup_address'),
            'pickMerchantThana' => (string) $s->get('courier.paperfly.pickup_thana'),
            'pickMerchantDistrict' => (string) $s->get('courier.paperfly.pickup_district'),
            'pickupMerchantPhone' => (string) ($s->get('courier.paperfly.pickup_phone') ?: $s->get('general.phone')),
            'productSizeWeight' => 'standard',
            'productBrief' => mb_substr($order->items()->pluck('product_name')->implode(', '), 0, 200),
            'packagePrice' => (string) round((float) $order->cod_amount, 2),
            'deliveryOption' => 'regular',
            'custname' => $order->name,
            'custaddress' => mb_substr(trim((string) ($opts['address'] ?? '')) ?: BdLocations::compose($order->address, $order->area, $order->upazila, $order->district), 0, 250),
            'customerThana' => $order->upazila,
            'customerDistrict' => $order->district,
            'custPhone' => $order->phone,
            'max_weight' => (string) max(0.1, (float) ($opts['pf_weight'] ?? 0.5)),
        ];
        $res = $this->http()->post(self::BASE.'/OrderPlacement', $body);
        CourierLog::record('paperfly', 'create', $body, $res, $order->id);

        $tn = $res->json('success.tracking_number');
        if (! $res->successful() || ! $tn) {
            throw new RuntimeException('Paperfly: '.($res->json('error.message') ?? $res->json('message') ?? 'HTTP '.$res->status()));
        }

        return [
            'consignment_id' => (string) $tn,
            'tracking_code' => (string) $tn,
            'tracking_url' => null,
            'status' => 'placed',
            'delivery_fee' => null,
        ];
    }

    public function status(Shipment $shipment): ?string
    {
        $body = ['ReferenceNumber' => $shipment->order?->order_no];
        $res = $this->http()->post(self::BASE.'/API-Order-Tracking', $body);
        CourierLog::record('paperfly', 'status', $body, $res, $shipment->order_id, $shipment->id);
        if (! $res->successful()) {
            return null;
        }

        return self::latest((array) ($res->json('success.trackingStatus.0') ?? $res->json('success.trackingStatus') ?? []));
    }

    /** Paperfly প্রতিটা ধাপের সময় আলাদা ঘরে দেয় — যে শেষ ধাপে সময় আছে সেটাই বর্তমান স্ট্যাটাস */
    public static function latest(array $t): ?string
    {
        foreach (['Returned', 'Delivered', 'PartialDelivery', 'PickedForDelivery', 'ReceivedAtPoint', 'inTransit', 'Pick'] as $step) {
            if (! empty($t[$step]) || ! empty($t[$step.'Time'])) {
                return $step;
            }
        }

        return null;
    }

    public function mapStatus(string $raw): ?string
    {
        return match (strtolower($raw)) {
            'delivered' => Order::DELIVERED,
            'partialdelivery' => Order::PARTIAL_DELIVERED,
            'pickedfordelivery', 'receivedatpoint', 'intransit' => Order::PROCESSING,
            'returned' => Order::RETURNED,
            default => null,
        };
    }
}
