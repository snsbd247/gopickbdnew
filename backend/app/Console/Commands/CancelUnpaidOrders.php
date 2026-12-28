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

    protected $description = 'Cancel prepaid (bKash / SSLCommerz / Nagad) orders that were never paid';

    public function handle(OrderStatusService $status): int
    {
        $n = 0;
        Order::whereIn('payment_method', \App\Services\Payment\OnlinePayments::PREPAID)
            // ওয়ালেট থেকে আংশিক দিয়ে বাকিটা অনলাইনে না দিলেও (ওয়ালেটের টাকা বাতিলে ফেরত যায়)
            ->where(fn ($q) => $q->where('payment_status', 'unpaid')
                ->orWhere(fn ($w) => $w->where('payment_status', 'partial')->where('wallet_used', '>', 0)->whereColumn('advance_paid', '<=', 'wallet_used')))
            ->where('status', Order::PENDING)
            ->where('created_at', '<', now()->subHours((int) $this->option('hours')))
            ->each(function (Order $order) use ($status, &$n) {
                try {
                    $status->change($order, Order::CANCELLED, 'Auto-cancelled: online payment not completed', null, 'system');
                    $n++;
                } catch (Throwable $e) {
                    report($e);
                }
            });

        $this->info("Cancelled {$n} unpaid order(s).");

        return self::SUCCESS;
    }
}
