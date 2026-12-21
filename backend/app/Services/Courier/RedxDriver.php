<?php

namespace App\Services\Courier;

use App\Models\CourierLog;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Settings\SettingsRepository;
use App\Support\BdLocations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * RedX Open API (মডিউল more_couriers, v1.34.0)। হেডার: API-ACCESS-TOKEN: Bearer <token>।
 * বুকিংয়ে RedX-এর নিজের এলাকা (delivery_area_id) লাগে — জেলা অনুযায়ী /areas থেকে আনা হয় (১ দিন ক্যাশ)।
 * স্ট্যাটাস: webhook (`/api/webhooks/courier/redx?token=…`) + polling।
 * ⚠️ লাইভের আগে RedX মার্চেন্ট প্যানেলের অফিসিয়াল API ডকুমেন্টেশন দেখে ফিল্ড যাচাই করতে হবে।
 */
class RedxDriver implements CourierDriver
{
    public function __construct(private SettingsRepository $settings) {}

    public function base(): string
    {
        return $this->settings->get('courier.redx.mode') === 'live'
            ? 'https://openapi.redx.com.bd/v1.0.0-beta'
            : 'https://sandbox.redx.com.bd/v1.0.0-beta';
    }

    public function configured(): bool
    {
        return (bool) $this->settings->get('courier.redx.token');
    }

    private function http()
    {
        return Http::acceptJson()->timeout(25)->withHeaders(['API-ACCESS-TOKEN' => 'Bearer '.$this->settings->get('courier.redx.token')]);
    }

    /** জেলার RedX এলাকা: [id => নাম] */
    public function areas(?string $district): array
    {
        $district = trim((string) $district);
        if ($district === '' || ! $this->configured()) {
            return [];
        }

        return Cache::remember('redx.areas.'.md5($this->base().'|'.mb_strtolower($district)), now()->addDay(), function () use ($district) {
            $res = $this->http()->get($this->base().'/areas', ['district_name' => $district]);
            if (! $res->successful()) {
                throw new RuntimeException('RedX: could not load areas (HTTP '.$res->status().')');
            }
            $out = [];
            foreach ((array) $res->json('areas') as $a) {
                if (isset($a['id'], $a['name'])) {
                    $out[(int) $a['id']] = (string) $a['name'];
                }
            }
            asort($out);

            return $out;
        });
    }

    /** থানা/এরিয়া/ঠিকানা থেকে RedX এলাকা আন্দাজ (bulk send-এ) */
    public function matchArea(?string $district, ?string $upazila, ?string $area, ?string $address): ?int
    {
        $areas = $this->areas($district);
        foreach ([$area, $upazila, $address] as $text) {
            if ($text && ($id = BdLocations::bestMatch($text, $areas, false)) !== null) {
                return (int) $id;
            }
        }

        return null;
    }

    public function create(Order $order, array $opts): array
    {
        $areaId = (int) ($opts['rx_area_id'] ?? 0)
            ?: $this->matchArea($order->district, $order->upazila, $order->area, $order->address)
            ?: throw new RuntimeException("RedX: choose the delivery area for {$order->order_no} (send one by one).");
        $areaName = $this->areas($order->district)[$areaId] ?? (string) ($order->area ?: $order->upazila);

        $body = array_filter([
            'customer_name' => $order->name,
            'customer_phone' => $order->phone,
            'delivery_area' => $areaName,
            'delivery_area_id' => $areaId,
            'customer_address' => mb_substr(trim((string) ($opts['address'] ?? '')) ?: BdLocations::compose($order->address, $order->area, $order->upazila, $order->district), 0, 250),
            'merchant_invoice_id' => $order->order_no,
            'cash_collection_amount' => (string) round((float) $order->cod_amount, 2),
            'parcel_weight' => (int) round(max(0.1, (float) ($opts['rx_weight'] ?? 0.5)) * 1000), // গ্রাম
            'instruction' => $opts['note'] ?? $order->customer_note,
            'value' => (string) round((float) $order->total, 2),
            'pickup_store_id' => $this->settings->get('courier.redx.pickup_store_id') ?: null,
        ], fn ($v) => $v !== null && $v !== '');
        $res = $this->http()->post($this->base().'/parcel', $body);
        CourierLog::record('redx', 'create', $body, $res, $order->id);

        $id = $res->json('tracking_id');
        if (! $res->successful() || ! $id) {
            throw new RuntimeException('RedX: '.($res->json('message') ?? 'HTTP '.$res->status()));
        }

        return [
            'consignment_id' => (string) $id,
            'tracking_code' => (string) $id,
            'tracking_url' => 'https://redx.com.bd/track-parcel/?trackingId='.rawurlencode((string) $id),
            'status' => 'pickup-pending',
            'delivery_fee' => null,
        ];
    }

    public function status(Shipment $shipment): ?string
    {
        $res = $this->http()->get($this->base().'/parcel/info/'.rawurlencode((string) $shipment->consignment_id));
        CourierLog::record('redx', 'status', ['id' => $shipment->consignment_id], $res, $shipment->order_id, $shipment->id);

        return $res->successful() ? ($res->json('parcel.status') ?: null) : null;
    }

    public function mapStatus(string $raw): ?string
    {
        return match (strtolower(trim($raw))) {
            'delivered' => Order::DELIVERED,
            'partial-delivered', 'partially-delivered' => Order::PARTIAL_DELIVERED,
            'ready-for-delivery', 'delivery-in-progress', 'agent-hold', 'agent-area-change' => Order::PROCESSING,
            'returned', 'agent-returned', 'returned-to-merchant' => Order::RETURNED,
            default => null, // pickup-pending, picked-up, agent-returning ইত্যাদি — Shipped-ই থাকে
        };
    }
}
