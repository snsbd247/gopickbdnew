<?php

namespace App\Services\Ledger;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * কাস্টমার আর সাপ্লায়ারের লেজার (খতিয়ান) — অর্ডার/পারচেজ/পেমেন্টের আসল ডাটা থেকে।
 * Accounting মডিউল বন্ধ থাকলেও কাজ করে।
 *
 * সাপ্লায়ার: Received পারচেজ = বিল (Credit, আমরা দেনাদার), পেমেন্ট = Debit। ব্যালান্স = আমাদের বাকি।
 * কাস্টমার: অর্ডার = Debit (কাস্টমারের কাছে পাওনা), পেমেন্ট/ডেলিভারিতে আদায় = Credit,
 *           বাতিল/রিটার্ন = উল্টো এন্ট্রি। ব্যালান্স > 0 = কাস্টমারের বাকি, < 0 = কাস্টমারকে ফেরত দেয়া বাকি।
 */
class PartyLedger
{
    /** @return array{opening:float,rows:Collection,debit:float,credit:float,closing:float} */
    public function supplier(Supplier $s, string $from, string $to): array
    {
        $rows = collect();
        $purchases = Purchase::where('supplier_id', $s->id)->where('status', Purchase::RECEIVED)->withSum('payments', 'amount')->get();
        foreach ($purchases as $p) {
            $date = $p->received_at ?? $p->purchase_date;
            $rows->push($this->row($date, 'Purchase '.$p->purchase_no.' received', $p->purchase_no, 0, (float) $p->total, $p->id));
            // পুরনো ডাটা: purchases.paid বাড়ানো হয়েছিল কিন্তু আলাদা পেমেন্ট লাইন নেই
            $gap = round((float) $p->paid - (float) $p->payments_sum_amount, 2);
            if ($gap > 0) {
                $rows->push($this->row($date, 'Paid with purchase '.$p->purchase_no, $p->purchase_no, $gap, 0, $p->id));
            }
        }
        foreach (SupplierPayment::where('supplier_id', $s->id)->with('purchase:id,purchase_no', 'account:id,name')->get() as $sp) {
            $rows->push($this->row($sp->paid_on, 'Payment'.($sp->account ? ' — '.$sp->account->name : '').($sp->reference ? ' ('.$sp->reference.')' : ''),
                $sp->purchase?->purchase_no, (float) $sp->amount, 0, $sp->id));
        }

        // সাপ্লায়ারকে মাল ফেরত (v1.36.0): দেনা কমে; বিল আগেই শোধ থাকলে সাপ্লায়ার টাকা ফেরত দেয়
        foreach (\App\Models\PurchaseReturn::where('supplier_id', $s->id)->with('purchase:id,purchase_no')->get() as $pr) {
            $rows->push($this->row($pr->created_at, 'Goods returned '.$pr->return_no, $pr->purchase?->purchase_no, (float) $pr->amount, 0, $pr->id));
            if ((float) $pr->refund_amount > 0) {
                $rows->push($this->row($pr->created_at, 'Money back from supplier '.$pr->return_no, $pr->purchase?->purchase_no, 0, (float) $pr->refund_amount, $pr->id));
            }
        }

        // বাকিতে কেনা সম্পদ (মডিউল fixed_assets, v1.46.0) — স্টকের পারচেজ নয়, দাম আলাদা দেয়া হয়
        foreach (\App\Models\FixedAsset::where('supplier_id', $s->id)->with('payments.account:id,name')->get() as $fa) {
            $rows->push($this->row($fa->purchase_date, 'Asset '.$fa->asset_no.' — '.$fa->name, $fa->asset_no, 0, $fa->cost, $fa->id));
            foreach ($fa->payments as $fp) {
                $rows->push($this->row($fp->paid_on, 'Payment for asset'.($fp->account ? ' — '.$fp->account->name : '').($fp->reference ? ' ('.$fp->reference.')' : ''), $fa->asset_no, $fp->amount, 0, $fp->id));
            }
        }

        // সাপ্লায়ারের ক্ষেত্রে ব্যালান্স = Credit − Debit (আমাদের দেনা)
        return $this->build($rows, $from, $to, fn ($r) => $r->credit - $r->debit);
    }

    /** @return array{opening:float,rows:Collection,debit:float,credit:float,closing:float} */
    public function customer(Customer $c, string $from, string $to): array
    {
        $rows = collect();
        $orders = Order::where('customer_id', $c->id)->get();
        $payments = Payment::whereIn('order_id', $orders->pluck('id'))->whereIn('status', ['completed', 'refunded'])->get()->groupBy('order_id');
        $received = \App\Models\OrderPayment::whereIn('order_id', $orders->pluck('id'))->where('method', '!=', 'wallet')->get()->groupBy('order_id');

        foreach ($orders as $o) {
            $no = $o->order_no;
            $rows->push($this->row($o->created_at, 'Order '.$no, $no, (float) $o->total, 0, $o->id));

            if ((float) $o->wallet_used > 0) {
                $rows->push($this->row($o->created_at, 'Paid from wallet', $no, 0, (float) $o->wallet_used, $o->id));
            }
            foreach ($payments->get($o->id, collect()) as $p) {
                $rows->push($this->row($p->created_at, 'bKash payment'.($p->trx_id ? ' (TrxID '.$p->trx_id.')' : ''), $no, 0, (float) $p->amount, $o->id));
                if ($p->status === 'refunded') {
                    $rows->push($this->row($p->updated_at, 'bKash refund'.($p->refund_trx_id ? ' ('.$p->refund_trx_id.')' : ''), $no, (float) $p->amount, 0, $o->id));
                }
            }

            // POS/ম্যানুয়াল পেমেন্ট (একাধিক পদ্ধতি, পরে বাকি আদায়)
            foreach ($received->get($o->id, collect()) as $rp) {
                $label = (\App\Models\OrderPayment::METHODS[$rp->method] ?? $rp->method).($rp->reference ? ' ('.$rp->reference.')' : '');
                $rows->push($this->row($rp->created_at, ($rp->is_due_collection ? 'Due collected — ' : 'Paid — ').$label, $no, 0, (float) $rp->amount, $o->id));
            }

            $wasDelivered = $o->delivered_at !== null;
            if ($o->isCounterSale()) {
                // POS: টাকা উপরের পেমেন্ট লাইনে; ফেরত হলে বিল উল্টো
                if ($o->status === Order::RETURNED) {
                    $rows->push($this->row($o->updated_at, 'Order returned', $no, 0, (float) $o->total, $o->id));
                }
            } elseif (in_array($o->status, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true)) {
                $cod = round((float) $o->total - (float) $o->advance_paid, 2);
                if ($cod > 0) {
                    $rows->push($this->row($o->delivered_at ?? $o->updated_at, 'Collected on delivery', $no, 0, $cod, $o->id));
                }
            } elseif (in_array($o->status, [Order::CANCELLED, Order::RETURNED], true)) {
                $at = $o->cancelled_at ?? $o->updated_at;
                // ডেলিভারির পর ফেরত: ডেলিভারিতে টাকা নেয়া হয়েছিল — সেটাও দেখাতে হবে, নইলে টাকা ফেরতের লাইনে কাস্টমার বাকিদার দেখায়
                $cod = round((float) $o->total - (float) $o->advance_paid, 2);
                if ($o->status === Order::RETURNED && $wasDelivered && $cod > 0) {
                    $rows->push($this->row($o->delivered_at, 'Collected on delivery', $no, 0, $cod, $o->id));
                }
                $rows->push($this->row($at, $o->status === Order::CANCELLED ? 'Order cancelled' : 'Order returned', $no, 0, (float) $o->total, $o->id));
                // বাতিল বা ডেলিভারির আগে ফেরত হলে ওয়ালেটের টাকা ওয়ালেটে ফেরত যায় (OrderStatusService)
                if ((float) $o->wallet_used > 0 && ($o->status === Order::CANCELLED || ! $wasDelivered)) {
                    $rows->push($this->row($at, 'Refunded to wallet', $no, (float) $o->wallet_used, 0, $o->id));
                }
            }
        }

        // মাল ফেরত (রিটার্ন): আংশিক ফেরতে মালের দাম Credit (পুরো অর্ডার Returned হলে উপরে পুরো বিলই উল্টেছে);
        // টাকা ফেরত দেয়া (ক্যাশ/বিকাশ/ব্যাংক/ওয়ালেট) = Debit — পুরো টাকা ফেরত দেয়া রিটার্ন মিলে শূন্য
        $byId = $orders->keyBy('id');
        $returns = \App\Models\ReturnRequest::whereIn('order_id', $orders->pluck('id'))->whereIn('status', ['received', 'completed'])->with('items')->get();
        foreach ($returns as $r) {
            $r->setRelation('order', $byId->get($r->order_id));
            $o = $byId->get($r->order_id);
            $no = $o?->order_no;
            if ($o && ! in_array($o->status, [Order::RETURNED, Order::CANCELLED], true) && $r->refund_method !== 'exchange' && ($v = $r->creditValue()) > 0) {
                $rows->push($this->row($r->received_at ?? $r->updated_at, 'Items returned '.$r->return_no, $no, 0, $v, $r->id));
            }
            if ($r->status === 'completed' && (float) $r->refund_amount > 0) {
                $how = \App\Models\ReturnRequest::REFUND_METHODS[$r->refund_method] ?? $r->refund_method;
                $rows->push($this->row($r->completed_at ?? $r->updated_at, 'Refund '.$r->return_no.' — '.$how, $no, (float) $r->refund_amount, 0, $r->id));
            }
        }

        // বাকির বেশি দেয়া টাকা ওয়ালেটে অগ্রিম (v1.36.0): টাকা পাওয়া গেল, আবার ওয়ালেটে গেল — পরে ওয়ালেট থেকে বিল শোধ হলে "Paid from wallet"
        $wallet = \App\Models\Wallet::where(['owner_type' => $c->getMorphClass(), 'owner_id' => $c->id])->value('id');
        if ($wallet) {
            foreach (\App\Models\WalletTransaction::where('wallet_id', $wallet)->where('type', 'advance')->get() as $t) {
                $rows->push($this->row($t->created_at, 'Advance received'.($t->note ? ' — '.$t->note : ''), null, 0, (float) $t->amount, $t->id));
                $rows->push($this->row($t->created_at, 'Kept in wallet (advance)', null, (float) $t->amount, 0, $t->id));
            }
        }

        return $this->build($rows, $from, $to, fn ($r) => $r->debit - $r->credit);
    }

    private function row(mixed $date, string $text, ?string $ref, float $debit, float $credit, int $key): object
    {
        return (object) ['date' => Carbon::parse($date ?? now()), 'text' => $text, 'ref' => $ref,
            'debit' => round($debit, 2), 'credit' => round($credit, 2), 'key' => $key];
    }

    private function build(Collection $rows, string $from, string $to, callable $effect): array
    {
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->endOfDay();
        $rows = $rows->sortBy(fn ($r) => $r->date->format('YmdHis').str_pad((string) $r->key, 10, '0', STR_PAD_LEFT))->values();

        $opening = round($rows->filter(fn ($r) => $r->date->lt($start))->sum($effect), 2);
        $bal = $opening;
        $in = $rows->filter(fn ($r) => $r->date->between($start, $end))->values()
            ->map(function ($r) use (&$bal, $effect) {
                $bal = round($bal + $effect($r), 2);
                $r->balance = $bal;

                return $r;
            });

        return [
            'opening' => $opening,
            'rows' => $in,
            'debit' => round($in->sum('debit'), 2),
            'credit' => round($in->sum('credit'), 2),
            'closing' => $bal,
        ];
    }
}
