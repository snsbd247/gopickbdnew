<?php

namespace App\Services\Order;

use App\Models\Order;

/**
 * কাস্টমারকে দেখানোর মতো অর্ডার তথ্য (ট্র্যাকিং পেজ, অ্যাকাউন্ট)।
 * অ্যাডমিন নোট, স্টাফের নাম, IP, ফ্রড ডাটা কখনো যায় না।
 */
class OrderTracking
{
    /** কাস্টমারকে দেখানো ধাপ (ক্রমানুসারে) */
    public const STEPS = [Order::PENDING, Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED];

    public function present(Order $order): array
    {
        $order->loadMissing(['items', 'histories']);

        $reached = $order->histories->sortBy('id')
            ->filter(fn ($h) => $h->from_status !== $h->to_status || $h->from_status === null)
            ->map(fn ($h) => ['status' => $h->to_status, 'at' => $h->created_at?->toIso8601String()])
            ->values();

        $atOf = fn (string $s) => $reached->firstWhere('status', $s)['at'] ?? null;
        $closed = in_array($order->status, [Order::CANCELLED, Order::RETURNED], true);

        // processing ধাপটা কাস্টমারের কাছে "confirmed"-এর অংশ
        $currentIdx = match ($order->status) {
            Order::PENDING, Order::ON_HOLD => 0,
            Order::CONFIRMED, Order::PROCESSING => 1,
            Order::SHIPPED => 2,
            Order::DELIVERED, Order::PARTIAL_DELIVERED => 3,
            default => -1,
        };

        return [
            'order_no' => $order->order_no,
            'status' => $order->status,
            'is_closed' => $closed,
            'created_at' => $order->created_at?->toIso8601String(),
            'steps' => collect(self::STEPS)->map(fn ($s, $i) => [
                'status' => $s,
                'done' => ! $closed && $i <= $currentIdx,
                'current' => ! $closed && $i === $currentIdx,
                'at' => $atOf($s) ?? ($s === Order::PENDING ? $order->created_at?->toIso8601String() : null),
            ])->values(),
            'closed_at' => $closed ? ($order->cancelled_at ?? $order->updated_at)?->toIso8601String() : null,
            'name' => $order->name,
            'phone' => $order->phone,
            'address' => $order->address,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'subtotal' => (float) $order->subtotal,
            'delivery_charge' => (float) $order->delivery_charge,
            'discount' => (float) $order->discount,
            'total' => (float) $order->total,
            'items' => $order->items->map(fn ($i) => [
                'name' => $i->product_name,
                'variant' => $i->variant_label,
                'qty' => $i->qty,
                'unit_price' => (float) $i->unit_price,
                'line_total' => (float) $i->line_total,
            ])->values(),
            'courier' => ($s = $order->latestShipment) ? [
                'name' => $s->courierLabel(),
                'tracking_code' => $s->tracking_code ?: $s->consignment_id,
                'tracking_url' => $s->tracking_url,
                'status' => $s->courier_status,
            ] : null,
            'track_token' => $order->publicToken(),
            'can_cancel' => CustomerCancellation::allowed($order),
        ];
    }

    /** শুধু অর্ডার নম্বর বা শুধু মোবাইল দিয়ে খুঁজলে: কাস্টমারের নাম, ফোন, ঠিকানা আর সই করা লিংক বাদ */
    public function presentPublic(Order $order): array
    {
        return array_diff_key($this->present($order), array_flip(['name', 'phone', 'address', 'track_token']));
    }
}
