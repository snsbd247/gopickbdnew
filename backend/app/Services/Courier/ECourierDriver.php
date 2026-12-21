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
 * eCourier API (মডিউল more_couriers, v1.34.0)। হেডার: USER-ID, API-KEY, API-SECRET।
 * জেলা/থানা/এরিয়ার নাম লাগে (আমাদের তালিকা থেকে)। স্ট্যাটাস: polling।
 * ⚠️ লাইভের আগে eCourier-এর অফিসিয়াল API ডকুমেন্ট দেখে package code আর ফিল্ড যাচাই করতে হবে।
 */
class ECourierDriver implements CourierDriver
{
    public function __construct(private SettingsRepository $settings) {}

    public function base(): string
    {
        return $this->settings->get('courier.ecourier.mode') === 'live'
            ? 'https://backoffice.ecourier.com.bd/api'
            : 'https://staging.ecourier.com.bd/api';
    }

    public function configured(): bool
    {
        return (bool) ($this->settings->get('courier.ecourier.user_id') && $this->settings->get('courier.ecourier.api_key')
            && $this->settings->get('courier.ecourier.api_secret') && $this->settings->get('courier.ecourier.package_code'));
    }

    private function http()
    {
        return Http::acceptJson()->asJson()->timeout(25)->withHeaders([
            'USER-ID' => (string) $this->settings->get('courier.ecourier.user_id'),
            'API-KEY' => (string) $this->settings->get('courier.ecourier.api_key'),
            'API-SECRET' => (string) $this->settings->get('courier.ecourier.api_secret'),
        ]);
    }

    public function create(Order $order, array $opts): array
    {
        if (! $order->district || ! $order->upazila) {
            throw new RuntimeException("eCourier: choose District / Thana for {$order->order_no} (send one by one).");
        }
        $body = [
            'recipient_name' => $order->name,
            'recipient_mobile' => $order->phone,
            'recipient_city' => $order->district,
            'recipient_thana' => $order->upazila,
            'recipient_area' => $order->area ?: $order->upazila,
            'recipient_address' => mb_substr(trim((string) ($opts['address'] ?? '')) ?: BdLocations::compose($order->address, $order->area, $order->upazila, $order->district), 0, 250),
            'package_code' => (string) $this->settings->get('courier.ecourier.package_code'),
            'product_price' => (string) round((float) $order->cod_amount, 2),
            'actual_product_price' => (string) round((float) $order->total, 2),
            'payment_method' => 'COD',
            'product_id' => $order->order_no,
            'number_of_item' => (string) max(1, (int) round((float) $order->items()->sum('qty'))),
            'parcel_type' => 'BOX',
            'comments' => (string) ($opts['note'] ?? $order->customer_note ?? ''),
        ];
        $res = $this->http()->post($this->base().'/order-place', $body);
        CourierLog::record('ecourier', 'create', $body, $res, $order->id);

        $id = $res->json('ID');
        if (! $res->successful() || ! $res->json('success') || ! $id) {
            $msg = $res->json('message');
            throw new RuntimeException('eCourier: '.(is_array($msg) ? implode(' ', array_map(fn ($m) => is_array($m) ? implode(' ', $m) : $m, $msg)) : ($msg ?? 'HTTP '.$res->status())));
        }

        return [
            'consignment_id' => (string) $id,
            'tracking_code' => (string) $id,
            'tracking_url' => null,
            'status' => 'placed',
            'delivery_fee' => null,
        ];
    }

    public function status(Shipment $shipment): ?string
    {
        $body = ['ecr' => $shipment->consignment_id];
        $res = $this->http()->post($this->base().'/track', $body);
        CourierLog::record('ecourier', 'status', $body, $res, $shipment->order_id, $shipment->id);
        if (! $res->successful()) {
            return null;
        }
        $steps = (array) ($res->json('query_data.status') ?? []);
        $last = end($steps);

        return is_array($last) ? ($last['status'] ?? null) : ($res->json('query_data.current_status') ?? null);
    }

    public function mapStatus(string $raw): ?string
    {
        $s = strtolower(trim($raw));

        return match (true) {
            str_contains($s, 'partial') && str_contains($s, 'deliver') => Order::PARTIAL_DELIVERED,
            (bool) preg_match('/^(parcel |successfully )?delivered\b/', $s) => Order::DELIVERED,
            (bool) preg_match('/^(parcel )?returned\b|returned to (merchant|sender)/', $s) => Order::RETURNED,
            str_contains($s, 'out for delivery'), str_contains($s, 'hold'), str_contains($s, 'received at') => Order::PROCESSING,
            default => null,
        };
    }
}
