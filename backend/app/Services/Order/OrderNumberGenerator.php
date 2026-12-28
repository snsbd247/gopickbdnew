<?php

namespace App\Services\Order;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * PREFIX-YYMMDD-N — দিনের ক্রমিক নম্বর ১ থেকে, সামনে শূন্য ছাড়া (GP-261212-1; মালিকের নির্দেশ 2026-12-12, আগে -0001)।
 * চেকআউটের transaction-এর ভেতরে ডাকতে হবে।
 */
class OrderNumberGenerator
{
    /** অর্ডার নম্বরের শুরু — Settings → General (দোকানভেদে আলাদা, কোডে কোনো দোকানের নাম নয়) */
    public const PREFIX = 'orders.number_prefix';

    public const DEFAULT_PREFIX = 'ORD';

    public static function prefix(): string
    {
        $p = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) app(\App\Services\Settings\SettingsRepository::class)->get(self::PREFIX)));

        return $p !== '' ? substr($p, 0, 6) : self::DEFAULT_PREFIX;
    }

    /**
     * Multi-branch চালু থাকলে শাখার কোডসহ, প্রতিটা শাখার আলাদা ক্রম: SP-MRP-261213-5 (Head office-এ কোড ছাড়া, আগের মতো)।
     */
    public function next(?int $branchId = null): string
    {
        $code = '';
        if (\App\Support\Branches::enabled()) {
            $b = \App\Models\Branch::find($branchId ?? \App\Support\Branches::currentId());
            $code = $b && ! $b->is_head_office ? $b->code.'-' : '';
        }
        $prefix = self::prefix().'-'.$code.now()->format('ymd').'-';

        // সংখ্যা হিসেবে সবচেয়ে বড় (লেখা হিসেবে সাজালে "-10" < "-9" হয়); পুরনো "-0004" ধাঁচও ঠিক পড়ে
        $rows = Order::withTrashed()->withoutGlobalScope('branch')
            ->where('order_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('order_no');
        $max = $rows->map(fn ($no) => (int) substr((string) $no, strlen($prefix)))->max() ?? 0;

        return $prefix.($max + 1);
    }

    /** একই সময়ে দুটো অর্ডারে নম্বর মিলে গেলে আবার চেষ্টা */
    public static function retryOnDuplicate(callable $fn, int $times = 3): mixed
    {
        while (true) {
            try {
                return DB::transaction($fn);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                if (--$times <= 0 || ! \Illuminate\Support\Str::contains($e->getMessage(), ['order_no', 'request_key'])) {
                    throw $e;
                }
            }
        }
    }
}
