<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Order\OrderStatusService;
use Illuminate\Console\Command;
use Throwable;

/**
 * বিকাশে পুরো পেমেন্টের অর্ডার নির্দিষ্ট সময়ে টাকা না দিলে বাতিল (স্টক ফেরত যায়)।
 * COD + অগ্রিম বাকি থাকলে বাতিল হয় না — স্টাফ কল করে সিদ্ধান্ত নেবে।
 */
class CancelUnpaidOrders extends Command
{
    protected $signature = 'orders:cancel-unpaid {--hours=2}';

    protected $description = 'Cancel bKash orders that were never paid';

    public function handle(OrderStatusService $status): int
    {
        $n = 0;
        Order::where('payment_method', 'bkash')
            ->where('payment_status', 'unpaid')
            ->where('status', Order::PENDING)
            ->where('created_at', '<', now()->subHours((int) $this->option('hours')))
            ->each(function (Order $order) use ($status, &$n) {
                try {
                    $status->change($order, Order::CANCELLED, 'Auto-cancelled: bKash payment not completed', null, 'system');
                    $n++;
                } catch (Throwable $e) {
                    report($e);
                }
            });

        $this->info("Cancelled {$n} unpaid order(s).");

        return self::SUCCESS;
    }
}
