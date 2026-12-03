<?php

namespace App\Services\Marketplace;

use App\Models\Category;
use App\Models\Product;
use App\Models\Vendor;
use App\Services\Settings\SettingsRepository;

/**
 * কমিশনের হার (ফেজ ১৫)। অগ্রাধিকার: প্রোডাক্ট → ক্যাটাগরি (না থাকলে তার মূল ক্যাটাগরি) → ভেন্ডর → ডিফল্ট (Settings → Marketplace)।
 * percent = বিক্রির %; fixed = প্রতি পিসে ৳ (বিক্রির টাকার বেশি নয়)। কোডে কোনো হার লেখা নেই — ডিফল্ট সেটিং থেকে।
 */
class CommissionService
{
    public const TYPES = ['percent' => '% of sale', 'fixed' => '৳ per unit'];

    public const DEFAULT_TYPE = 'marketplace.commission_type';
    public const DEFAULT_VALUE = 'marketplace.commission_value';

    public function __construct(private SettingsRepository $settings) {}

    /** @return array{0: string, 1: float, 2: string} [type, rate, source] */
    public function rateFor(?Product $p, ?Vendor $v): array
    {
        $own = fn ($m) => $m && in_array($m->commission_type, ['percent', 'fixed'], true) && $m->commission_value !== null;

        if ($own($p)) {
            return [$p->commission_type, (float) $p->commission_value, 'product'];
        }
        $cat = $p?->category_id ? Category::find($p->category_id) : null;
        foreach ([$cat, $cat?->parent_id ? Category::find($cat->parent_id) : null] as $c) {
            if ($own($c)) {
                return [$c->commission_type, (float) $c->commission_value, 'category'];
            }
        }
        if ($own($v)) {
            return [$v->commission_type, (float) $v->commission_value, 'vendor'];
        }
        $type = (string) $this->settings->get(self::DEFAULT_TYPE, 'percent');

        return [in_array($type, ['percent', 'fixed'], true) ? $type : 'percent', max(0, (float) $this->settings->get(self::DEFAULT_VALUE, 0)), 'default'];
    }

    /** প্ল্যাটফর্মের কমিশন (০ থেকে বিক্রির টাকা পর্যন্ত) */
    public static function compute(float $sale, float $qty, string $type, float $rate): float
    {
        $c = $type === 'fixed' ? $rate * $qty : $sale * $rate / 100;

        return round(max(0, min($sale, $c)), 2);
    }
}
