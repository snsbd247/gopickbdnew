<?php

namespace App\Services\Order;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/** PREFIX-YYMMDD-XXXX (দিনের ক্রমিক নম্বর)। চেকআউটের transaction-এর ভেতরে ডাকতে হবে। */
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

    public function next(): string
    {
        $prefix = self::prefix().'-'.now()->format('ymd').'-';

        $last = Order::withTrashed()
            ->where('order_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('order_no')
            ->value('order_no');

        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** একই সময়ে দুটো অর্ডারে নম্বর মিলে গেলে আবার চেষ্টা */
    public static function retryOnDuplicate(callable $fn, int $times = 3): mixed
    {
        while (true) {
            try {
                return DB::transaction($fn);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                if (--$times <= 0 || ! str_contains($e->getMessage(), 'order_no')) {
                    throw $e;
                }
            }
        }
    }
}
