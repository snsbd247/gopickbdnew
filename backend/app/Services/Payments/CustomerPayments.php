<?php

namespace App\Services\Payments;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PosSession;
use App\Models\User;
use App\Services\Wallet\WalletService;
use App\Sync\Node;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * কাস্টমারের কাছ থেকে বাকির টাকা নেয়া (v1.36.0, মালিক 2026-12-22)।
 *
 * - শুধু দোকানের বিক্রি (Sales + POS, Order::COUNTER_SOURCES), ডেলিভার্ড, payment_status unpaid/partial —
 *   অনলাইন COD অর্ডার এখানে আসে না (সেগুলোর টাকা কুরিয়ার থেকে)।
 * - কাস্টমার ধরে টাকা: পুরনো বিল আগে (FIFO)। যেমন বাকি 2000/5000/3000/6000/4000, দিল 12000 →
 *   ১,২,৩ পুরো শোধ, ৪-এ 2000 (বাকি 4000), ৫ যেমন ছিল।
 * - বাকির চেয়ে বেশি দিলে বাড়তিটা কাস্টমারের Wallet-এ অগ্রিম (Wallet মডিউল চালু + মূল সাইট); না হলে নেয়া হয় না।
 * - এক পেমেন্টের সব লাইনে একই receipt_no — একটা মানি রিসিট।
 * - হিসাবের খাতা: প্রতিটা OrderPayment → AutoPoster::orderPaymentReceived ("Due collected"); অগ্রিম → Wallet / ক্যাশ।
 */
class CustomerPayments
{
    /** হাতে টাকা নেয়ার পদ্ধতি (ওয়ালেট বাদ) */
    public static function methods(): array
    {
        return array_diff_key(OrderPayment::METHODS, ['wallet' => true]);
    }

    /** বাকির চেয়ে বেশি টাকা ওয়ালেটে অগ্রিম রাখা যাবে? (ওয়ালেট শাখার PC-তে লেখা যায় না) */
    public static function canTakeAdvance(): bool
    {
        return WalletService::on() && ! Node::isLocal();
    }

    /** ইনভয়েসে এখনো টাকা নেয়া যায়? (দোকানের বিক্রি, ডেলিভার্ড, বাকি আছে) */
    public static function canReceiveOn(Order $o): bool
    {
        return $o->isCounterSale() && $o->status === Order::DELIVERED && $o->posDue() > 0.009;
    }

    /** কাস্টমারের বাকি বিল — পুরনোটা আগে */
    public static function dueBills(Customer $c, bool $lock = false): Collection
    {
        $q = Order::where('customer_id', $c->id)->whereIn('source', Order::COUNTER_SOURCES)
            ->whereIn('payment_status', ['unpaid', 'partial'])->where('status', Order::DELIVERED)
            ->orderBy('created_at')->orderBy('id');

        return ($lock ? $q->lockForUpdate() : $q)->get()->filter(fn (Order $o) => $o->posDue() > 0.009)->values();
    }

    /**
     * টাকা কোন বিলে কতটা যাবে (প্রিভিউ আর সেভ একই নিয়মে)।
     *
     * @return array{rows: array<int, array{order: Order, due: float, take: float, left: float}>, total_due: float, applied: float, extra: float}
     */
    public static function plan(Collection $bills, float $amount): array
    {
        $left = round(max(0, $amount), 2);
        $rows = [];
        $total = 0.0;
        foreach ($bills as $o) {
            $due = $o->posDue();
            $total = round($total + $due, 2);
            $take = round(min($due, $left), 2);
            $left = round($left - $take, 2);
            $rows[] = ['order' => $o, 'due' => $due, 'take' => $take, 'left' => round($due - $take, 2)];
        }

        return ['rows' => $rows, 'total_due' => $total, 'applied' => round(max(0, $amount) - $left, 2), 'extra' => $left];
    }

    public function preview(Customer $c, float $amount): array
    {
        return static::plan(static::dueBills($c), $amount);
    }

    /**
     * কাস্টমার ধরে টাকা নেয়া (প্রোফাইল, Due book, POS-এর "Collect due")।
     *
     * @return array{receipt_no: string, applied: float, advance: float, payments: Collection}
     */
    public function receive(Customer $c, float $amount, string $method, ?string $reference, ?string $note, User $by, ?PosSession $session = null, bool $allowAdvance = true): array
    {
        $amount = round($amount, 2);
        if ($amount <= 0 || ! array_key_exists($method, static::methods())) {
            throw new RuntimeException('Invalid payment.');
        }

        return DB::transaction(function () use ($c, $amount, $method, $reference, $note, $by, $session, $allowAdvance) {
            $plan = static::plan(static::dueBills($c, true), $amount);
            if ($plan['extra'] > 0.009) {
                if (! $allowAdvance || ! static::canTakeAdvance()) {
                    throw new RuntimeException($plan['total_due'] > 0
                        ? 'Amount is more than the due (৳'.number_format($plan['total_due'], 2).').'
                        : 'This customer has no due.');
                }
            }
            if ($plan['applied'] <= 0 && $plan['extra'] <= 0) {
                throw new RuntimeException('This customer has no due.');
            }

            $receipt = OrderPayment::nextReceiptNo();
            $payments = collect();
            foreach ($plan['rows'] as $row) {
                if ($row['take'] <= 0) {
                    continue;
                }
                $payments->push($this->record($row['order'], $row['take'], $method, $reference, $note, $receipt, $by, $session));
            }
            if ($plan['extra'] > 0.009) {
                app(WalletService::class)->move($c, $plan['extra'], 'advance', null,
                    'Extra paid with '.$receipt.' ('.(static::methods()[$method] ?? $method).')'.($reference ? ' '.$reference : ''),
                    static::accountKey($method), $by);
            }

            return ['receipt_no' => $receipt, 'applied' => $plan['applied'], 'advance' => $plan['extra'], 'payments' => $payments];
        });
    }

    /** একটা ইনভয়েসে টাকা নেয়া (Sales তালিকা / বিক্রির পাতা) — বাকির বেশি নয় */
    public function receiveOnInvoice(Order $o, float $amount, string $method, ?string $reference, ?string $note, User $by): OrderPayment
    {
        $amount = round($amount, 2);
        if ($amount <= 0 || ! array_key_exists($method, static::methods())) {
            throw new RuntimeException('Invalid payment.');
        }

        return DB::transaction(function () use ($o, $amount, $method, $reference, $note, $by) {
            $o = Order::whereKey($o->id)->lockForUpdate()->firstOrFail();
            if (! $o->isCounterSale() || $o->status !== Order::DELIVERED) {
                throw new RuntimeException('Payment can be received only on a completed shop sale.');
            }
            $due = $o->posDue();
            if ($due <= 0.009) {
                throw new RuntimeException('This invoice has no due.');
            }
            if ($amount > $due + 0.009) {
                throw new RuntimeException('Amount is more than the due (৳'.number_format($due, 2).').');
            }

            return $this->record($o, $amount, $method, $reference, $note, OrderPayment::nextReceiptNo(), $by, null);
        });
    }

    private function record(Order $o, float $amount, string $method, ?string $reference, ?string $note, string $receipt, User $by, ?PosSession $session): OrderPayment
    {
        $p = OrderPayment::create([
            'order_id' => $o->id, 'pos_session_id' => $session?->id, 'method' => $method, 'amount' => $amount,
            'reference' => $reference ? mb_substr(trim($reference), 0, 100) : null, 'is_due_collection' => true,
            'received_by' => $by->id, 'receipt_no' => $receipt, 'note' => $note ? mb_substr(trim($note), 0, 255) : null,
        ]);
        $o->forceFill(['payment_status' => $o->posDue() <= 0.009 ? 'paid' : 'partial'])->save();

        return $p;
    }

    /** পদ্ধতি → হিসাবের খাত (ওয়ালেটের অগ্রিমের অন্য দিক) */
    public static function accountKey(string $method): string
    {
        return match ($method) {
            'bkash' => 'bkash',
            'nagad' => 'nagad',
            'bank', 'card', 'cheque' => 'bank',
            default => 'cash',
        };
    }

    /** কাস্টমারের দোকানের হিসাবের সারাংশ (প্রোফাইলের কার্ড) */
    public static function summary(Customer $c): array
    {
        $sales = Order::where('customer_id', $c->id)->whereIn('source', Order::COUNTER_SOURCES)->whereNotIn('status', [Order::CANCELLED]);
        $ids = (clone $sales)->pluck('id');
        // কেনা আর দেয়া একই বিলগুলোর (ফেরত দেয়া বিল বাদ — তার টাকা রিটার্নে ফেরত যায়)
        $kept = (clone $sales)->where('status', '!=', Order::RETURNED);
        $bought = (float) (clone $kept)->sum('total');
        $paid = (float) OrderPayment::whereIn('order_id', (clone $kept)->select('id'))->where('method', '!=', 'wallet')->sum('amount') + (float) (clone $kept)->sum('wallet_used');
        $returns = \App\Models\ReturnRequest::where('customer_id', $c->id)->whereNotIn('status', ['rejected', 'cancelled']);

        return [
            'bought' => round($bought, 2),
            'paid' => round($paid, 2),
            'due' => \App\Services\Pos\PosService::customerDue($c),
            'returns' => (clone $returns)->count(),
            'refunded' => round((float) (clone $returns)->where('status', 'completed')->sum('refund_amount'), 2),
            'last' => (clone $sales)->latest('created_at')->value('created_at'),
            'sales' => $ids->count(),
            'wallet' => WalletService::on() ? app(WalletService::class)->balanceOf($c) : null,
        ];
    }
}
