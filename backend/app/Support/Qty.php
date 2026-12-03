<?php

namespace App\Support;

use App\Models\Product;

/**
 * পরিমাণের এক জায়গা (plan.md §১৪.ঙ-ক — ওজনে বিক্রি)।
 * - ডাটাবেসে পরিমাণ/স্টক decimal(12,3)। পিসের পণ্যে সবসময় পূর্ণসংখ্যা, ওজনের পণ্যে ৩ ঘর পর্যন্ত দশমিক।
 * - দেখানোর সময় অপ্রয়োজনীয় শূন্য বাদ: 2.000 → "2", 1.250 → "1.25"।
 */
class Qty
{
    public const UNITS = ['pcs' => 'pcs', 'kg' => 'kg', 'g' => 'g', 'litre' => 'litre', 'ml' => 'ml', 'dozen' => 'dozen', 'pack' => 'pack'];

    /** ৩ ঘরে রাউন্ড করা সংখ্যা */
    public static function of(mixed $v): float
    {
        return round((float) $v, 3);
    }

    /** ওজনে বিক্রির মডিউল চালু কিনা (বন্ধ থাকলে সব পণ্য পিসে চলে) */
    public static function looseOn(): bool
    {
        return Modules::enabled('loose');
    }

    public static function weighed(?Product $p): bool
    {
        return $p !== null && (bool) $p->sold_by_weight && self::looseOn();
    }

    /** পণ্য অনুযায়ী ঠিক করা পরিমাণ: পিসে পূর্ণসংখ্যা (নিচে কাটা), ওজনে ৩ ঘর */
    public static function forProduct(?Product $p, mixed $v): float
    {
        $v = self::of($v);

        return self::weighed($p) ? $v : (float) floor($v + 1e-9);
    }

    /** পরিমাণ ঠিক আছে কিনা (পিসে দশমিক চলবে না) */
    public static function validFor(?Product $p, mixed $v): bool
    {
        $v = self::of($v);

        return $v > 0 && (self::weighed($p) || abs($v - round($v)) < 1e-9);
    }

    /** "2", "1.25" */
    public static function fmt(mixed $v): string
    {
        $s = number_format(self::of($v), 3, '.', '');

        return rtrim(rtrim($s, '0'), '.') ?: '0';
    }

    /** "2", "1.25 kg" — পিসে একক দেখায় না */
    public static function label(mixed $v, ?string $unit): string
    {
        return self::fmt($v).($unit && $unit !== 'pcs' ? ' '.$unit : '');
    }
}
