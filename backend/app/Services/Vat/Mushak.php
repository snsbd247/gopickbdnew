<?php

namespace App\Services\Vat;

use App\Models\Order;
use App\Models\Purchase;
use App\Services\Accounting\Vat;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * VAT Mushak (মডিউল vat_mushak, v1.30.0 — plan.md §১৪.জ-৮) — NBR-এর কাগজের হিসাব।
 * - Mushak 6.3: প্রতিটা বিক্রির কর চালান (অর্ডার থেকে, লাইনে লাইনে VAT ভাগ করে)।
 * - Mushak 6.2: বিক্রির রেজিস্টার (মাসে ডেলিভারি হওয়া অর্ডার — VAT-এর হিসাব অর্ডারেই আছে, Settings → VAT)।
 * - Mushak 6.1: কেনার রেজিস্টার (মাসে Received পারচেজ, বিলের ভেতরের VAT = input VAT)।
 * - Mushak 9.1-এর মূল অঙ্ক: বিক্রির VAT − কেনার VAT = দিতে হবে।
 * এগুলো হিসাবের সহায়তা — রিটার্ন জমা দেয়া হয় NBR-এর অনলাইন পোর্টালে।
 */
class Mushak
{
    public const MODULE = 'vat_mushak';

    public const BIN = 'mushak.bin';

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    public function bin(): ?string
    {
        return $this->settings->get(self::BIN) ?: null;
    }

    /** অর্ডারের পণ্যের দাম (VAT ছাড়া), VAT, দাম VAT-সহ ছিল কিনা */
    public static function split(Order $o): array
    {
        $vat = round((float) ($o->vat_amount ?? 0), 2);
        $goods = round((float) $o->subtotal - (float) $o->discount, 2);
        $inclusive = $vat > 0 && abs($goods + (float) $o->delivery_charge - (float) $o->total) < 0.01;

        return ['value' => round($inclusive ? $goods - $vat : $goods, 2), 'vat' => $vat, 'inclusive' => $inclusive];
    }

    /** Mushak 6.2 — বিক্রির রেজিস্টার */
    public function sales(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return Order::withoutGlobalScope('branch')->with('customer:id,bin')
            ->whereIn('status', [Order::DELIVERED, Order::PARTIAL_DELIVERED])
            ->whereBetween('delivered_at', [$from, $to])->orderBy('delivered_at')->get()
            ->map(function (Order $o) {
                $s = self::split($o);

                return ['date' => $o->delivered_at, 'no' => $o->order_no, 'buyer' => $o->name, 'bin' => $o->customer?->bin,
                    'value' => $s['value'], 'vat' => $s['vat'], 'delivery' => round((float) $o->delivery_charge, 2), 'total' => round((float) $o->total, 2)];
            });
    }

    /** Mushak 6.1 — কেনার রেজিস্টার */
    public function purchases(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return Purchase::withoutGlobalScope('branch')->with('supplier:id,name,bin')
            ->where('status', Purchase::RECEIVED)->whereBetween('received_at', [$from, $to])->orderBy('received_at')->get()
            ->map(fn (Purchase $p) => ['date' => $p->received_at, 'no' => $p->purchase_no, 'invoice' => $p->supplier_invoice,
                'supplier' => $p->supplier?->name, 'bin' => $p->supplier?->bin,
                'value' => round((float) $p->total - (float) $p->vat_amount, 2), 'vat' => round((float) $p->vat_amount, 2), 'total' => round((float) $p->total, 2)]);
    }

    /** Mushak 9.1-এর মূল অঙ্ক */
    public function summary(CarbonInterface $from, CarbonInterface $to): array
    {
        $s = $this->sales($from, $to);
        $p = $this->purchases($from, $to);
        $out = round($s->sum('vat'), 2);
        $in = round($p->sum('vat'), 2);

        return ['sales_value' => round($s->sum('value'), 2), 'output_vat' => $out, 'sales_count' => $s->count(),
            'purchase_value' => round($p->sum('value'), 2), 'input_vat' => $in, 'purchase_count' => $p->count(),
            'payable' => round($out - $in, 2)];
    }

    /** Mushak 6.3-এর লাইন: ছাড় আর VAT লাইনের দামের অনুপাতে ভাগ */
    public static function lines(Order $o): array
    {
        $o->loadMissing('items');
        $s = self::split($o);
        $sub = (float) $o->subtotal;
        $rate = $s['value'] > 0 && $s['vat'] > 0 ? round($s['vat'] / $s['value'] * 100, 2) : (float) app(Vat::class)->rate();
        $rows = [];
        $leftVat = $s['vat'];
        $leftValue = $s['value'];
        $n = $o->items->count();
        foreach ($o->items->values() as $k => $i) {
            $share = $sub > 0 ? (float) $i->line_total / $sub : 0;
            $last = $k === $n - 1;
            $vat = $last ? $leftVat : round($s['vat'] * $share, 2);
            $value = $last ? $leftValue : round($s['value'] * $share, 2);
            $leftVat = round($leftVat - $vat, 2);
            $leftValue = round($leftValue - $value, 2);
            $rows[] = ['name' => $i->product_name.($i->variant_label ? ' ('.$i->variant_label.')' : ''), 'qty' => (float) $i->qty, 'unit' => $i->unit ?: 'pcs',
                'unit_price' => (float) $i->qty > 0 ? round($value / (float) $i->qty, 2) : $value, 'value' => $value, 'rate' => $rate, 'vat' => $vat, 'total' => round($value + $vat, 2)];
        }

        return $rows;
    }
}
