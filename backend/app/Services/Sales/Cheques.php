<?php

namespace App\Services\Sales;

use App\Models\Cheque;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\Payments\CustomerPayments;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * চেকে বিক্রি (v1.37.0): চেক পাস না হওয়া পর্যন্ত বিল বাকি ("চেক পেন্ডিং")।
 * Cleared → ওই বিলে টাকা জমা (পদ্ধতি cheque, হিসাবে ব্যাংক); বিলের বাকির চেয়ে বেশি হলে বাকিটা কাস্টমারের অন্য বাকি বিলে (পুরনো আগে)।
 * Bounced → কিছু জমা হয় না, বিল বাকিই থাকে।
 */
class Cheques
{
    public function record(Order $o, array $c, float $amount, ?User $by): Cheque
    {
        foreach (['cheque_no' => 'Cheque number', 'bank_name' => 'Bank name', 'cheque_date' => 'Cheque date'] as $k => $label) {
            if (trim((string) ($c[$k] ?? '')) === '') {
                throw new RuntimeException('Enter the '.mb_strtolower($label).'.');
            }
        }

        return Cheque::create([
            'order_id' => $o->id, 'customer_id' => $o->customer_id, 'cheque_no' => mb_substr(trim($c['cheque_no']), 0, 50),
            'bank_name' => mb_substr(trim($c['bank_name']), 0, 100), 'cheque_date' => $c['cheque_date'], 'amount' => round($amount, 2),
            'status' => 'pending', 'created_by' => $by?->id,
        ]);
    }

    public function clear(Cheque $ch, User $by): Cheque
    {
        return DB::transaction(function () use ($ch, $by) {
            $ch = Cheque::lockForUpdate()->findOrFail($ch->id);
            if ($ch->status !== 'pending') {
                throw new RuntimeException('This cheque is already '.$ch->status.'.');
            }
            $o = $ch->order;
            $ref = 'Cheque '.$ch->cheque_no.' ('.$ch->bank_name.')';
            $left = round((float) $ch->amount, 2);
            $receipt = null;
            $due = $o->posDue();
            if ($due > 0.009) {
                $take = min($due, $left);
                $receipt = app(CustomerPayments::class)->receiveOnInvoice($o, $take, 'cheque', $ref, null, $by)->receipt_no;
                $left = round($left - $take, 2);
            }
            if ($left > 0.009) {
                if (! $o->customer) {
                    throw new RuntimeException('The cheque is more than the invoice due.');
                }
                $receipt = app(CustomerPayments::class)->receive($o->customer, $left, 'cheque', $ref, null, $by)['receipt_no'];
            }
            $ch->update(['status' => 'cleared', 'settled_at' => now(), 'settled_by' => $by->id, 'receipt_no' => $receipt]);

            return $ch;
        });
    }

    public function bounce(Cheque $ch, User $by, ?string $note = null): Cheque
    {
        if ($ch->status !== 'pending') {
            throw new RuntimeException('This cheque is already '.$ch->status.'.');
        }
        $ch->update(['status' => 'bounced', 'settled_at' => now(), 'settled_by' => $by->id, 'note' => $note ? mb_substr($note, 0, 255) : null]);

        return $ch;
    }

    public static function pendingFor(Order $o): float
    {
        return round((float) Cheque::where('order_id', $o->id)->where('status', 'pending')->sum('amount'), 2);
    }
}
