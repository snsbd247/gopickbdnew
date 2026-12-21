<?php

namespace App\Services\Payments;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * সাপ্লায়ারকে টাকা দেয়া, সাপ্লায়ার ধরে (v1.36.0): পুরনো পারচেজ আগে (FIFO), এক ভাউচার নম্বর (PV-…)।
 * মোট বাকির বেশি দেয়া যায় না। প্রতিটা লাইন → AutoPoster::supplierPaid।
 */
class SupplierPayments
{
    /** বাকি থাকা Received পারচেজ — পুরনোটা আগে */
    public static function dueBills(Supplier $s, bool $lock = false): Collection
    {
        $q = Purchase::where('supplier_id', $s->id)->where('status', Purchase::RECEIVED)
            ->whereRaw(Purchase::DUE_SQL.' > 0.009')->orderBy('purchase_date')->orderBy('id');

        return ($lock ? $q->lockForUpdate() : $q)->get();
    }

    /** @return array{rows: array<int, array{purchase: Purchase, due: float, take: float, left: float}>, total_due: float, applied: float, extra: float} */
    public static function plan(Collection $bills, float $amount): array
    {
        $left = round(max(0, $amount), 2);
        $rows = [];
        $total = 0.0;
        foreach ($bills as $p) {
            $due = $p->due();
            $total = round($total + $due, 2);
            $take = round(min($due, $left), 2);
            $left = round($left - $take, 2);
            $rows[] = ['purchase' => $p, 'due' => $due, 'take' => $take, 'left' => round($due - $take, 2)];
        }

        return ['rows' => $rows, 'total_due' => $total, 'applied' => round(max(0, $amount) - $left, 2), 'extra' => $left];
    }

    /** @return array{receipt_no: string, applied: float, payments: Collection} */
    public function pay(Supplier $s, float $amount, ?int $accountId, ?string $reference, ?string $note, ?User $by, ?string $date = null): array
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new RuntimeException('Enter an amount.');
        }

        return DB::transaction(function () use ($s, $amount, $accountId, $reference, $note, $by, $date) {
            $plan = static::plan(static::dueBills($s, true), $amount);
            if ($plan['total_due'] <= 0) {
                throw new RuntimeException('Nothing is due to this supplier.');
            }
            if ($plan['extra'] > 0.009) {
                throw new RuntimeException('Amount is more than the due (৳'.number_format($plan['total_due'], 2).').');
            }
            $receipt = SupplierPayment::nextReceiptNo();
            $payments = collect();
            foreach ($plan['rows'] as $row) {
                if ($row['take'] <= 0) {
                    continue;
                }
                $p = $row['purchase'];
                $payments->push(SupplierPayment::create([
                    'supplier_id' => $s->id, 'purchase_id' => $p->id, 'paid_on' => $date ?? now()->toDateString(), 'amount' => $row['take'],
                    'account_id' => $accountId, 'reference' => $reference ? mb_substr(trim($reference), 0, 100) : null,
                    'receipt_no' => $receipt, 'note' => $note ? mb_substr(trim($note), 0, 255) : null, 'created_by' => $by?->id,
                ]));
                $p->update(['paid' => round((float) $p->paid + $row['take'], 2)]);
            }

            return ['receipt_no' => $receipt, 'applied' => $plan['applied'], 'payments' => $payments];
        });
    }

    /** সাপ্লায়ারের প্রোফাইলের কার্ড */
    public static function summary(Supplier $s): array
    {
        $received = Purchase::where('supplier_id', $s->id)->where('status', Purchase::RECEIVED);
        $returns = \App\Models\PurchaseReturn::where('supplier_id', $s->id);

        return [
            'bought' => round((float) (clone $received)->sum('total'), 2),
            'paid' => round((float) (clone $received)->sum('paid'), 2),
            'due' => round($s->due(), 2),
            'returns' => (clone $returns)->count(),
            'returned' => round((float) (clone $returns)->sum('amount'), 2),
            'purchases' => (clone $received)->count(),
            'last' => (clone $received)->max('purchase_date'),
        ];
    }
}
