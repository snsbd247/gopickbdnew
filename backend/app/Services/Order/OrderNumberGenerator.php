<?php

namespace App\Services\Order;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/** NR-YYMMDD-XXXX (দিনের ক্রমিক নম্বর)। চেকআউটের transaction-এর ভেতরে ডাকতে হবে। */
class OrderNumberGenerator
{
    public function next(): string
    {
        $prefix = 'NR-'.now()->format('ymd').'-';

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
