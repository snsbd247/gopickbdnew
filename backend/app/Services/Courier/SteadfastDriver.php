<?php

namespace App\Services\Courier;

use App\Models\CourierLog;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Steadfast Courier API (Api-Key + Secret-Key হেডার)।
 * ⚠️ লাইভের আগে Steadfast মার্চেন্ট প্যানেলের অফিসিয়াল API ডকুমেন্টেশন দেখে base URL/ফিল্ড যাচাই করতে হবে।
 */
class SteadfastDriver implements CourierDriver
{
    public const BASE = 'https://portal.packzy.com/api/v1';

    public function __construct(private SettingsRepository $settings) {}

    public function configured(): bool
    {
        return (bool) ($this->settings->get('courier.steadfast.api_key') && $this->settings->get('courier.steadfast.secret_key'));
    }

    private function http()
    {
        return Http::acceptJson()->timeout(25)->withHeaders([
            'Api-Key' => $this->settings->get('courier.steadfast.api_key'),
            'Secret-Key' => $this->settings->get('courier.steadfast.secret_key'),
        ]);
    }

    /**
     * কাস্টমারের ডেলিভারি রেকর্ড (সব মার্চেন্ট মিলিয়ে) — GET /fraud_check/score/{phone}।
     * পুরনো /fraud_check/{phone} 2026-09-27 থেকে সব ০ দেয়, তাই ব্যবহার হয় না।
     * delivered_count/cancelled_count অনেক সময় null (Steadfast দেখায় না) — তখন হার × volume_range থেকে আনুমানিক সংখ্যা।
     * সার্চের কোটা ছোট (মার্চেন্টের বুকিং অনুযায়ী) — ফলাফল FraudCheckService ২৪ ঘণ্টা ক্যাশ করে।
     */
    public function customerSuccess(string $phone): ?array
    {
        $res = $this->http()->get(self::BASE.'/fraud_check/score/'.rawurlencode($phone));
        CourierLog::record('steadfast', 'fraud', ['phone' => $phone], $res);
        if (! $res->successful()) {
            return null;
        }

        return self::parseScore((array) $res->json());
    }

    /** @return array{total:int, delivered:int, returned:int, estimated?:bool, reports?:int} */
    public static function parseScore(array $d): array
    {
        $reports = (int) ($d['total_reports'] ?? 0);
        $extra = $reports > 0 ? ['reports' => $reports] : [];

        if (isset($d['delivered_count']) || isset($d['cancelled_count'])) {
            $ok = (int) ($d['delivered_count'] ?? 0);
            $bad = (int) ($d['cancelled_count'] ?? 0);

            return ['total' => $ok + $bad, 'delivered' => $ok, 'returned' => $bad] + $extra;
        }

        // সংখ্যা নেই: volume_range ("2", "10+", "50+") × হার থেকে আনুমানিক
        $n = (int) preg_replace('/\D.*/', '', (string) ($d['volume_range'] ?? ''));
        if ($n > 0 && isset($d['delivery_ratio'])) {
            $ok = (int) round($n * (float) $d['delivery_ratio'] / 100);
            $bad = isset($d['cancellation_ratio']) ? (int) round($n * (float) $d['cancellation_ratio'] / 100) : max(0, $n - $ok);

            return ['total' => $ok + $bad, 'delivered' => $ok, 'returned' => $bad, 'estimated' => true] + $extra;
        }

        return ['total' => 0, 'delivered' => 0, 'returned' => 0] + $extra;
    }

    public function create(Order $order, array $opts): array
    {
        $body = [
            'invoice' => $order->order_no,
            'recipient_name' => $order->name,
            'recipient_phone' => $order->phone,
            // জেলা/থানা/এরিয়া ঠিকানার শেষে (Steadfast-এর API-তে আলাদা ঘর নেই; ঠিকানা পড়ে হাব ঠিক করে)
            'recipient_address' => mb_substr(trim((string) ($opts['address'] ?? '')) ?: \App\Support\BdLocations::compose($order->address, $order->area, $order->upazila, $order->district), 0, 250),
            'cod_amount' => (float) $order->cod_amount,
            'note' => $opts['note'] ?? $order->customer_note,
        ];
        $res = $this->http()->post(self::BASE.'/create_order', $body);
        CourierLog::record('steadfast', 'create', $body, $res, $order->id);

        $c = $res->json('consignment');
        if (! $res->successful() || ! $c || empty($c['consignment_id'])) {
            $msg = $res->json('message') ?? ($res->json('errors') ? json_encode($res->json('errors')) : 'HTTP '.$res->status());
            throw new RuntimeException('Steadfast: '.$msg);
        }

        return [
            'consignment_id' => (string) $c['consignment_id'],
            'tracking_code' => $c['tracking_code'] ?? null,
            // Steadfast নিজের লিংক দেয় (`/tl/<token>`); `/t/<tracking_code>` কাজ করে না (v1.16.2)
            'tracking_url' => self::trackingLink($c['tracking_link'] ?? null),
            'status' => $c['status'] ?? 'in_review',
            'delivery_fee' => null,
        ];
    }

    public function status(Shipment $shipment): ?string
    {
        $res = $this->http()->get(self::BASE.'/status_by_cid/'.$shipment->consignment_id);
        CourierLog::record('steadfast', 'status', ['cid' => $shipment->consignment_id], $res, $shipment->order_id, $shipment->id);

        return $res->successful() ? $res->json('delivery_status') : null;
    }

    /** শুধু Steadfast-এর নিজের https লিংক রাখা হয় */
    public static function trackingLink(mixed $link): ?string
    {
        $link = is_string($link) ? trim($link) : '';

        return preg_match('#^https://(www\.)?steadfast\.com\.bd/#i', $link) ? mb_substr($link, 0, 255) : null;
    }

    public function mapStatus(string $raw): ?string
    {
        return match (strtolower($raw)) {
            'delivered' => Order::DELIVERED,
            'partial_delivered' => Order::PARTIAL_DELIVERED,
            // in_review = Shipped-ই থাকে; pending = Steadfast-এর "Delivery processing" (অনুমোদনের অপেক্ষার ধাপও এখনো চলমান)
            'pending', 'hold', 'delivered_approval_pending', 'partial_delivered_approval_pending', 'cancelled_approval_pending' => Order::PROCESSING,
            'cancelled' => Order::RETURNED, // পাঠানোর পর কুরিয়ার বাতিল = ফেরত
            default => null,
        };
    }
}
