<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Payment\OnlinePayments;
use Illuminate\Console\Command;
use Throwable;

/**
 * ক্রেতা টাকা দিয়েছেন কিন্তু ব্রাউজার বন্ধ/নেটওয়ার্ক কেটে যাওয়ায় আমরা জানতে পারিনি — গেটওয়েকে আবার জিজ্ঞেস করে টাকা জমা করে।
 * orders:cancel-unpaid (২ ঘণ্টা) চলার আগেই ধরা পড়ে।
 */
class RecheckPayments extends Command
{
    protected $signature = 'payments:recheck {--minutes=5} {--hours=6}';

    protected $description = 'Ask the payment gateway again about payments that were started but never finished';

    public function handle(OnlinePayments $payments): int
    {
        $n = 0;
        $end = microtime(true) + 45; // শেয়ার্ড হোস্টিং: এক মিনিটের কমে শেষ
        Payment::where('status', Payment::INITIATED)->whereNotNull('gateway_payment_id')
            ->whereBetween('created_at', [now()->subHours((int) $this->option('hours')), now()->subMinutes((int) $this->option('minutes'))])
            ->with('order')->latest('id')->limit(40)->get()
            ->each(function (Payment $p) use ($payments, $end, &$n) {
                if (microtime(true) > $end || ! $p->order || $p->order->isDemo()) {
                    return;
                }
                try {
                    $n += $payments->recheck($p) ? 1 : 0;
                } catch (Throwable $e) {
                    report($e);
                }
            });
        $this->info("Found {$n} paid payment(s).");

        return self::SUCCESS;
    }
}
