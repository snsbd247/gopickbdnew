<?php

namespace App\Services\Report;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** অর্ডার CSV এক্সপোর্ট (Excel-এ খোলা যায়; বাংলা ঠিক দেখাতে UTF-8 BOM দেয়া হয়) */
class OrderCsvExporter
{
    public const HEADERS = [
        'Order no', 'Date', 'Source', 'Landing page', 'Status', 'Payment method', 'Payment status',
        'Customer', 'Phone', 'Email', 'Address', 'Delivery area', 'Items',
        'Subtotal', 'Delivery charge', 'Discount', 'Total', 'Advance paid', 'COD amount',
        'Courier', 'Tracking', 'Fraud risk', 'Success %', 'UTM source', 'UTM medium', 'UTM campaign', 'Created by',
    ];

    public function download(Builder $query, string $filename = 'orders.csv'): StreamedResponse
    {
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::HEADERS);
            (clone $query)->with(['items', 'landingPage:id,slug', 'latestShipment', 'fraudCheck:id,success_ratio', 'deliveryZone', 'creator:id,name'])
                ->reorder()->orderBy('orders.id')
                ->chunkById(300, function ($orders) use ($out) {
                    foreach ($orders as $o) {
                        fputcsv($out, self::row($o));
                    }
                }, 'orders.id', 'id');
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function row(Order $o): array
    {
        $s = $o->latestShipment;

        return array_map([self::class, 'safe'], [
            $o->order_no,
            $o->created_at?->format('Y-m-d H:i'),
            Order::SOURCES[$o->source] ?? $o->source,
            $o->landingPage?->slug,
            Order::STATUSES[$o->status] ?? $o->status,
            $o->payment_method,
            $o->payment_status,
            $o->name,
            $o->phone,
            $o->email,
            $o->address,
            $o->deliveryZone?->name,
            $o->items->map(fn ($i) => $i->product_name.($i->variant_label ? ' ('.$i->variant_label.')' : '').' x'.$i->qty)->implode('; '),
            (float) $o->subtotal,
            (float) $o->delivery_charge,
            (float) $o->discount,
            (float) $o->total,
            (float) $o->advance_paid,
            (float) $o->cod_amount,
            $s?->courierLabel(),
            $s?->tracking_code,
            $o->risk_level,
            $o->fraudCheck?->success_ratio,
            $o->utm_source,
            $o->utm_medium,
            $o->utm_campaign,
            $o->creator?->name,
        ]);
    }

    /** CSV injection ঠেকানো: = + - @ দিয়ে শুরু হওয়া টেক্সট Excel ফর্মুলা হিসেবে চলবে না */
    public static function safe(mixed $v): mixed
    {
        if (is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$v;
        }

        return $v;
    }
}
