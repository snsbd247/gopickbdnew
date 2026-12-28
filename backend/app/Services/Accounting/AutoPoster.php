<?php

namespace App\Services\Accounting;

use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\Shipment;
use App\Models\SupplierPayment;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ব্যবসার ঘটনা থেকে নিজে থেকে জার্নাল এন্ট্রি (ফেজ ১০)। Accounting মডিউল চালু থাকলেই।
 * কোনো এন্ট্রি ব্যর্থ হলে (যেমন লক তারিখ) মূল কাজ (অর্ডার, পেমেন্ট) আটকায় না — লগে লেখা হয়।
 *
 * | ঘটনা                     | ডেবিট                                   | ক্রেডিট |
 * |--------------------------|-----------------------------------------|---------|
 * | অর্ডার ডেলিভারি          | অগ্রিম (Customer advances) + COD পাওনা (কুরিয়ার/কাস্টমার), Sales discount, COGS | Sales, Delivery income, VAT payable, Inventory |
 * | ডেলিভারির পর রিটার্ন      | উপরের এন্ট্রি উল্টো                     |         |
 * | বিকাশ পেমেন্ট            | bKash                                   | Customer advances |
 * | বিকাশ রিফান্ড             | Customer advances                       | bKash |
 * | কুরিয়ার COD পাওয়া       | ব্যাংক/বিকাশ (COD − চার্জ), Courier charges | Courier receivable |
 * | পারচেজ Received          | Inventory                               | Supplier payable |
 * | সাপ্লায়ার পেমেন্ট       | Supplier payable                        | ক্যাশ/বিকাশ/ব্যাংক |
 * | খরচ                      | খরচের ক্যাটাগরির হিসাব                    | ক্যাশ/বিকাশ/ব্যাংক |
 */
class AutoPoster
{
    public function __construct(private Ledger $ledger, private ChartOfAccounts $coa, private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled('accounting');
    }

    private function safely(callable $fn): void
    {
        if (! self::on()) {
            return;
        }
        try {
            $fn();
        } catch (Throwable $e) {
            Log::warning('Accounting auto-post failed: '.$e->getMessage());
            report($e);
        }
    }

    public function orderDelivered(Order $o): void
    {
        $this->safely(function () use ($o) {
            $o->loadMissing('items', 'shipments');
            $total = round((float) $o->total, 2);
            $vat = round((float) ($o->vat_amount ?? 0), 2);
            $vatInclusive = $vat > 0 && abs(((float) $o->subtotal - (float) $o->discount) + (float) $o->delivery_charge - $total) < 0.01;
            $advance = min(round((float) $o->advance_paid, 2), $total);
            $rest = round($total - $advance, 2);
            $viaCourier = $o->shipments->isNotEmpty();
            // মেরামতের বিল (মডিউল repairs): সার্ভিস চার্জ "Repair income"-এ, পার্টস আগের মতো Sales-এ
            $goods = (float) $o->subtotal;
            $service = (float) $o->items->whereNull('product_id')->sum('line_total');
            $service = $service > 0 && $goods > 0 && ($o->service_kind || \App\Models\RepairJob::where('order_id', $o->id)->exists()) ? round($service - ($vatInclusive ? $vat * $service / $goods : 0), 2) : 0.0;

            $lines = [
                ['account' => $this->coa->get('customer_advance'), 'debit' => $advance, 'memo' => 'Paid in advance', 'customer_id' => $o->customer_id],
                ['account' => $this->coa->get($viaCourier ? 'courier_receivable' : 'customer_receivable'), 'debit' => $rest,
                    'memo' => $viaCourier ? 'COD to collect from courier' : 'Due from customer', 'customer_id' => $o->customer_id],
                ['account' => $this->coa->get('sales_discount'), 'debit' => (float) $o->discount, 'memo' => $o->coupon_code ? 'Coupon '.$o->coupon_code : 'Discount'],
                ['account' => $this->coa->get('sales'), 'credit' => round($goods - ($vatInclusive ? $vat : 0) - $service, 2)],
                ...($service > 0 ? [['account' => $this->coa->get($o->service_kind ? 'service_income' : 'repair_income'), 'credit' => $service, 'memo' => $o->service_kind ? (\App\Services\Sales\ServiceBill::KINDS[$o->service_kind] ?? 'Service') : 'Repair service charge']] : []),
                ['account' => $this->coa->get('delivery_income'), 'credit' => (float) $o->delivery_charge],
                ['account' => $this->coa->get('vat_payable'), 'credit' => $vat],
            ];
            $cogs = round($o->items->sum(fn ($i) => (float) $i->qty * (float) ($i->unit_cost ?? CostResolver::unitCost($i->product_id, $i->product_variant_id) ?? 0)), 2);
            if ($cogs > 0) {
                $lines[] = ['account' => $this->coa->get('cogs'), 'debit' => $cogs, 'memo' => 'Cost of items sold'];
                $lines[] = ['account' => $this->coa->get('inventory'), 'credit' => $cogs];
            }
            $this->ledger->post(now(), $lines, [
                'type' => 'auto', 'source' => $o, 'event' => 'order.delivered',
                'narration' => 'Order '.$o->order_no.' delivered — '.$o->name,
            ]);
        });
    }

    public function orderReturnedAfterDelivery(Order $o): void
    {
        $this->safely(fn () => \Illuminate\Support\Facades\DB::transaction(function () use ($o) { // উল্টো + সংশোধন একসাথে, নয়তো কোনোটাই না
            $entry = $this->ledger->find($o, 'order.delivered');
            if (! $entry || $entry->is_reversed || ! $this->ledger->reverseFor($o, 'order.delivered', 'order '.$o->order_no.' returned')) {
                return;
            }
            $this->afterFullReturn($o, $entry);
        }));
    }

    /**
     * ডেলিভারির এন্ট্রি পুরো উল্টানোর পর দুটো সংশোধন (একই অর্ডারে একবারই):
     * ১) কাস্টমার যে টাকা দিয়ে ফেলেছে (কুরিয়ারের COD সেটেল / দোকানে পেমেন্ট) — উল্টো এন্ট্রি সেটা পাওনা থেকে কেটেছে, তাই পাওনা ঋণাত্মক।
     *    Dr পাওনা / Cr Customer advances: টাকা কাস্টমারের অগ্রিম হিসেবে থাকে, রিটার্নের রিফান্ড (Customer advances / ক্যাশ) মিলে শূন্য।
     * ২) আগের আংশিক রিটার্ন (বিক্রি বইয়ে থাকা অবস্থায় গ্রহণ): তার মালের খরচ আগেই COGS থেকে ফেরত/ক্ষতি হিসেবে ধরা — উল্টো এন্ট্রি
     *    আবার পুরো COGS ফেরত দিয়েছে, তাই Dr COGS / Cr Inventory; আর তার রিফান্ড Sales returns-এ — Dr Customer advances / Cr Sales returns।
     */
    private function afterFullReturn(Order $o, \App\Models\JournalEntry $delivered): void
    {
        $o->load('shipments');
        // ডেলিভারির এন্ট্রিতে বাকি কোন পাওনায় উঠেছিল (কুরিয়ার না কাস্টমার) — এখনকার শিপমেন্ট নয়, এন্ট্রির লাইন দেখে
        $courier = $this->coa->get('courier_receivable');
        $recvKey = $delivered->lines->where('account_id', $courier->id)->sum('debit') > 0 ? 'courier_receivable' : 'customer_receivable';
        $recv = $this->coa->get($recvKey);
        $booked = round((float) $delivered->lines->where('account_id', $recv->id)->sum('debit'), 2);
        $paid = $recvKey === 'courier_receivable'
            ? (float) $o->shipments->where('cod_settled', true)->sum('cod_amount')
            : (float) $o->orderPayments()->where('method', '!=', 'wallet')->sum('amount') + ($o->isCounterSale() ? (float) $o->wallet_used : 0.0);
        $paid = round(min($booked, $paid), 2);
        // আংশিক রিটার্নে ধারের বিলের যে অংশ কমেছিল (return.credit) — পুরো বিক্রি উল্টেছে, তাই সেটাও উল্টায়
        foreach (\App\Models\ReturnRequest::where('order_id', $o->id)->get() as $rr) {
            $this->ledger->reverseFor($rr, 'return.credit', 'order '.$o->order_no.' returned');
        }
        if ($paid > 0) {
            $this->ledger->post(now(), [
                ['account' => $recv, 'debit' => $paid, 'memo' => 'Already paid by the customer', 'customer_id' => $o->customer_id],
                ['account' => $this->coa->get('customer_advance'), 'credit' => $paid, 'memo' => 'To refund on return', 'customer_id' => $o->customer_id],
            ], ['type' => 'auto', 'source' => $o, 'event' => 'order.returned_paid',
                'narration' => 'Order '.$o->order_no.' returned — money already received kept as customer advance']);
        }

        $done = \App\Models\ReturnRequest::with('items')->where('order_id', $o->id)->where('revenue_recognized', true)
            ->whereIn('status', ['received', 'completed'])->get();
        $cost = round($done->sum(fn ($r) => $r->items->sum(fn ($i) => round($i->qty * (float) ($i->unit_cost ?? 0), 2))), 2);
        $refunded = round((float) $done->where('status', 'completed')->sum('refund_amount'), 2);
        $lines = [];
        if ($cost > 0) {
            $lines[] = ['account' => $this->coa->get('cogs'), 'debit' => $cost, 'memo' => 'Earlier partial return(s)'];
            $lines[] = ['account' => $this->coa->get('inventory'), 'credit' => $cost];
        }
        if ($refunded > 0) {
            $lines[] = ['account' => $this->coa->get('customer_advance'), 'debit' => $refunded, 'memo' => 'Already refunded', 'customer_id' => $o->customer_id];
            $lines[] = ['account' => $this->coa->get('sales_returns'), 'credit' => $refunded];
        }
        if ($lines) {
            $this->ledger->post(now(), $lines, ['type' => 'auto', 'source' => $o, 'event' => 'order.returned_partials',
                'narration' => 'Order '.$o->order_no.' returned — earlier partial return(s) '.$done->pluck('return_no')->implode(', ')]);
        }
    }

    /**
     * ধারের বিলের মাল ফেরত, টাকা ফেরত নয় (বা কম): বাকি কমে — Dr Sales returns / Cr Customer receivable।
     * খোলা বাকির বেশি নয় (বাকি = ডেলিভারিতে ওঠা পাওনা − পাওয়া টাকা − আগের রিটার্নে কমা অংশ)।
     */
    public function returnCredited(\App\Models\ReturnRequest $r, float $credit): void
    {
        $this->safely(function () use ($r, $credit) {
            $o = $r->order;
            $sale = $o ? $this->ledger->find($o, 'order.delivered') : null;
            if (! $sale || $credit <= 0) {
                return;
            }
            $recv = $this->coa->get('customer_receivable');
            $paid = (float) $o->orderPayments()->where('method', '!=', 'wallet')->sum('amount') + ($o->isCounterSale() ? (float) $o->wallet_used : 0.0);
            $before = \App\Models\ReturnRequest::where('order_id', $o->id)->whereKeyNot($r->id)->get()
                ->sum(fn ($x) => (float) ($this->ledger->find($x, 'return.credit')?->total ?? 0));
            $open = (float) $sale->lines->where('account_id', $recv->id)->sum('debit') - $paid - $before;
            $credit = round(min($credit, $open), 2);
            if ($credit <= 0) {
                return;
            }
            $this->ledger->post(now(), [
                ['account' => $this->coa->get('sales_returns'), 'debit' => $credit, 'customer_id' => $o->customer_id],
                ['account' => $recv, 'credit' => $credit, 'memo' => 'Goods returned on a credit bill', 'customer_id' => $o->customer_id],
            ], ['type' => 'auto', 'source' => $r, 'event' => 'return.credit', 'branch_id' => $o->branch_id,
                'narration' => $r->return_no.' — goods returned, due of order '.$o->order_no.' reduced']);
        });
    }

    public function orderDeliveryUndone(Order $o): void
    {
        $this->safely(fn () => $this->ledger->reverseFor($o, 'order.delivered', 'order '.$o->order_no.' delivery undone'));
    }

    public function paymentCompleted(Payment $p): void
    {
        $this->safely(fn () => $this->ledger->post(now(), [
            ['account' => $this->coa->get(self::gatewayAccount($p)), 'debit' => (float) $p->amount, 'memo' => 'TrxID '.$p->trx_id],
            ['account' => $this->coa->get('customer_advance'), 'credit' => (float) $p->amount, 'customer_id' => $p->order?->customer_id],
        ], ['type' => 'auto', 'source' => $p, 'event' => 'payment.completed', 'narration' => \App\Services\Payment\OnlinePayments::label($p->method).' payment for order '.$p->order?->order_no]));
    }

    public function paymentRefunded(Payment $p): void
    {
        $this->safely(fn () => $this->ledger->post(now(), [
            ['account' => $this->coa->get('customer_advance'), 'debit' => (float) $p->amount, 'customer_id' => $p->order?->customer_id],
            ['account' => $this->coa->get(self::gatewayAccount($p)), 'credit' => (float) $p->amount, 'memo' => 'Refund '.$p->refund_trx_id],
        ], ['type' => 'auto', 'source' => $p, 'event' => 'payment.refunded', 'narration' => \App\Services\Payment\OnlinePayments::label($p->method).' refund for order '.$p->order?->order_no]));
    }

    /** অনলাইন পেমেন্টের টাকা কোথায় জমা: বিকাশ → bKash, Nagad → Nagad, SSLCommerz → ব্যাংক (সেটেলমেন্ট ব্যাংকে আসে) */
    private static function gatewayAccount(Payment $p): string
    {
        return match ($p->method) {
            'nagad' => 'nagad',
            'sslcommerz' => 'bank',
            default => 'bkash',
        };
    }

    public function codSettled(Shipment $s): void
    {
        $this->safely(function () use ($s) {
            $cod = round((float) $s->cod_amount, 2);
            $fee = round((float) $s->delivery_fee, 2);
            // নিজের রাইডার (মডিউল riders): টাকা অফিসে যেভাবে জমা হলো (ক্যাশ/বিকাশ...), ফি = রাইডার যা রেখে দিলেন
            $into = $s->courier === Shipment::RIDER && $s->rider_deposit_id
                ? $this->coa->forMethod(\App\Models\RiderDeposit::whereKey($s->rider_deposit_id)->value('method'), $s->order?->branch_id)
                : $this->coa->get((string) $this->settings->get('accounting.cod_account', 'bank'));
            if ($cod <= 0 && $fee <= 0) {
                return;
            }
            $net = round($cod - $fee, 2); // আগে দাম দেয়া পার্সেলে COD < ফি: টাকা আসে না, ফি যায়
            $this->ledger->post(now(), [
                ['account' => $into, $net < 0 ? 'credit' : 'debit' => abs($net), 'memo' => $s->settlement_ref],
                ['account' => $this->coa->get('courier_fees'), 'debit' => $fee, 'memo' => $s->courier === Shipment::RIDER ? $s->courierLabel() : ($s->courier_name ?? $s->courier)],
                ['account' => $this->coa->get('courier_receivable'), 'credit' => $cod],
            ], ['type' => 'auto', 'source' => $s, 'event' => 'cod.settled',
                'narration' => 'COD received from '.($s->courier === Shipment::RIDER ? $s->courierLabel() : ($s->courier_name ?? $s->courier)).' — order '.$s->order?->order_no]);
        });
    }

    public function codUnsettled(Shipment $s): void
    {
        $this->safely(fn () => $this->ledger->reverseFor($s, 'cod.settled', 'COD receipt undone'));
    }

    public function purchaseReceived(Purchase $p): void
    {
        $this->safely(fn () => $this->ledger->post($p->received_at ?? now(), [
            ['account' => $this->coa->get('inventory'), 'debit' => (float) $p->total, 'memo' => $p->purchase_no],
            ['account' => $this->coa->get('supplier_payable'), 'credit' => (float) $p->total, 'supplier_id' => $p->supplier_id],
        ], ['type' => 'auto', 'source' => $p, 'event' => 'purchase.received', 'narration' => 'Purchase '.$p->purchase_no.' received — '.$p->supplier?->name]));
    }

    /** গ্যারেজ: বাইরে করানো কাজের কার্ড বাতিল — সাপ্লায়ারের দেনা থাকে, খরচটা ক্ষতি (বিলে COGS হওয়ার কথা ছিল) */
    public function outsideWorkLost(\App\Models\RepairJob $job, float $cost): void
    {
        $this->safely(fn () => $this->ledger->post(now(), [
            ['account' => $this->coa->get('damage_loss'), 'debit' => $cost, 'memo' => $job->job_no],
            ['account' => $this->coa->get('inventory'), 'credit' => $cost],
        ], ['type' => 'auto', 'source' => $job, 'event' => 'garage.outside_lost', 'narration' => 'Outside work of cancelled job '.$job->job_no]));
    }

    /** POS/ম্যানুয়াল টাকা পাওয়া: Cash/Bank/বিকাশ/নগদ ← Customer receivable (ওয়ালেটের এন্ট্রি WalletService নিজে দেয়) */
    public function orderPaymentReceived(\App\Models\OrderPayment $p): void
    {
        if ($p->method === 'wallet') {
            return;
        }
        $this->safely(fn () => $this->ledger->post($p->created_at ?? now(), [
            // মেরামতের অগ্রিম আগেই ক্যাশে বসেছে — এখানে শুধু অগ্রিম থেকে পাওনায়
            ['account' => $p->method === 'advance' ? $this->coa->get('customer_advance') : $this->coa->forMethod($p->method, $p->order?->branch_id), 'debit' => (float) $p->amount, 'memo' => $p->reference],
            ['account' => $this->coa->get('customer_receivable'), 'credit' => (float) $p->amount, 'customer_id' => $p->order?->customer_id],
        ], ['type' => 'auto', 'source' => $p, 'event' => 'order.payment',
            'narration' => ($p->is_due_collection ? 'Due collected' : ($p->order?->source === Order::SOURCE_STORE ? 'Sale payment' : 'POS payment')).' ('.(\App\Models\OrderPayment::METHODS[$p->method] ?? $p->method).') — order '.$p->order?->order_no]));
    }

    /** POS শিফট বন্ধ: ড্রয়ারে কম হলে খরচ (Cash over / short), বেশি হলে উল্টো — ক্যাশ বুক আর ড্রয়ার মেলে */
    public function posShiftClosed(\App\Models\PosSession $s): void
    {
        $diff = round((float) $s->difference, 2);
        if ($diff == 0.0) {
            return;
        }
        $this->safely(function () use ($s, $diff) {
            $cash = $this->coa->cashFor($s->branch_id);
            $os = $this->coa->get('cash_over_short');
            $this->ledger->post($s->closed_at ?? now(), [
                ['account' => $diff < 0 ? $os : $cash, 'debit' => abs($diff)],
                ['account' => $diff < 0 ? $cash : $os, 'credit' => abs($diff)],
            ], ['type' => 'auto', 'source' => $s, 'event' => 'pos.shift_difference',
                'narration' => 'Shift #'.$s->id.' cash '.($diff < 0 ? 'short' : 'over').' — '.$s->terminal?->name]);
        });
    }

    /** POS Cash in / out (কারণসহ): ক্যাশ ↔ ব্যাংক, মালিকের মূলধন/তোলা, অন্য আয় */
    public function posCashMoved(\App\Models\PosCashMovement $m): void
    {
        $key = \App\Models\PosCashMovement::PURPOSES[$m->type][$m->purpose][1] ?? null;
        if (! $key) {
            return;
        }
        $this->safely(function () use ($m, $key) {
            $cash = $this->coa->cashFor($m->session?->branch_id);
            $other = $this->coa->get($key);
            $amt = (float) $m->amount;
            $this->ledger->post($m->created_at ?? now(), [
                ['account' => $m->type === 'in' ? $cash : $other, 'debit' => $amt, 'memo' => $m->reason],
                ['account' => $m->type === 'in' ? $other : $cash, 'credit' => $amt, 'memo' => $m->reason],
            ], ['type' => 'auto', 'source' => $m, 'event' => 'pos.cash_'.$m->type,
                'narration' => 'POS cash '.$m->type.': '.$m->purposeLabel().' (shift #'.$m->pos_session_id.')']);
        });
    }

    /** ওয়ারেন্টির বাইরে মেরামতের চার্জ নেয়া হলো (মডিউল serials): Dr ক্যাশ/বিকাশ/ব্যাংক / Cr Other income */
    public function warrantyCharge(\App\Models\WarrantyClaim $c): void
    {
        if ((float) $c->charge <= 0) {
            return;
        }
        $this->safely(fn () => $this->ledger->post(now(), [
            ['account' => $this->coa->forMethod($c->charge_method), 'debit' => (float) $c->charge, 'memo' => $c->claim_no],
            ['account' => $this->coa->get('other_income'), 'credit' => (float) $c->charge, 'memo' => $c->name],
        ], ['type' => 'auto', 'source' => $c, 'event' => 'warranty.charge', 'narration' => 'Repair charge '.$c->claim_no.' — '.$c->name]));
    }

    /** ভাড়ার জামানত (মডিউল rentals): ফেরত দেয়ার টাকা, তাই আয় নয়, দেনা */
    public function rentalDeposit(\App\Models\Rental $r): void
    {
        $this->safely(fn () => $this->ledger->post(now(), [
            ['account' => $this->coa->forMethod($r->deposit_method), 'debit' => (float) $r->deposit_paid, 'memo' => $r->rental_no],
            ['account' => $this->coa->get('rental_deposit'), 'credit' => (float) $r->deposit_paid, 'customer_id' => $r->customer_id, 'memo' => $r->rental_no],
        ], ['type' => 'auto', 'source' => $r, 'event' => 'rental.deposit', 'narration' => 'Deposit for rental '.$r->rental_no]));
    }

    /** জামানত শেষ: যেটুকু বিলে গেছে তার টাকা বিলের পেমেন্টে ঢুকেছে (তাই একই খাত থেকে বাদ), বাকিটা কাস্টমারকে ফেরত */
    public function rentalDepositBack(\App\Models\Rental $r, string $back): void
    {
        $this->safely(fn () => $this->ledger->post(now(), [
            ['account' => $this->coa->get('rental_deposit'), 'debit' => (float) $r->deposit_paid, 'customer_id' => $r->customer_id, 'memo' => $r->rental_no],
            ['account' => $this->coa->forMethod($r->deposit_method), 'credit' => round($r->deposit_paid - $r->deposit_back, 2), 'memo' => 'Used for the bill'],
            ['account' => $this->coa->forMethod($back), 'credit' => (float) $r->deposit_back, 'memo' => 'Given back'],
        ], ['type' => 'auto', 'source' => $r, 'event' => 'rental.deposit_back', 'narration' => 'Deposit of rental '.$r->rental_no.' closed']));
    }

    public function supplierPaid(SupplierPayment $sp): void
    {
        $this->safely(fn () => $this->ledger->post($sp->paid_on ?? now(), [
            ['account' => $this->coa->get('supplier_payable'), 'debit' => (float) $sp->amount, 'supplier_id' => $sp->supplier_id, 'memo' => $sp->purchase?->purchase_no],
            ['account' => $sp->account ?? $this->coa->get('cash'), 'credit' => (float) $sp->amount, 'memo' => $sp->reference],
        ], ['type' => 'auto', 'source' => $sp, 'event' => 'supplier.paid', 'narration' => 'Payment to '.$sp->supplier?->name]));
    }

    /**
     * সাপ্লায়ারকে মাল ফেরত (v1.36.0): Supplier payable / Inventory (কেনা দামে)।
     * বিল আগেই শোধ থাকলে সাপ্লায়ারের ফেরত দেয়া টাকা: Cash-Bank / Supplier payable।
     */
    public function purchaseReturned(\App\Models\PurchaseReturn $r): void
    {
        $this->safely(function () use ($r) {
            $this->ledger->post($r->return_date ?? now(), [
                ['account' => $this->coa->get('supplier_payable'), 'debit' => (float) $r->amount, 'supplier_id' => $r->supplier_id, 'memo' => $r->purchase?->purchase_no],
                ['account' => $this->coa->get('inventory'), 'credit' => (float) $r->amount, 'memo' => $r->return_no],
            ], ['type' => 'auto', 'source' => $r, 'event' => 'purchase.returned', 'narration' => 'Goods returned to '.$r->supplier?->name.' — '.$r->return_no]);
            if ((float) $r->refund_amount > 0) {
                $this->ledger->post($r->return_date ?? now(), [
                    ['account' => $r->refundAccount ?? $this->coa->get('cash'), 'debit' => (float) $r->refund_amount, 'memo' => $r->return_no],
                    ['account' => $this->coa->get('supplier_payable'), 'credit' => (float) $r->refund_amount, 'supplier_id' => $r->supplier_id],
                ], ['type' => 'auto', 'source' => $r, 'event' => 'purchase.return_refund', 'narration' => 'Money back from '.$r->supplier?->name.' — '.$r->return_no]);
            }
        });
    }

    /** কোম্পানির ফেরত (মডিউল pharmacy): টাকা হাতে এলে — সাপ্লায়ারের ক্রেডিট আগেই damage.supplier-এ বসেছে */
    public function companyReturnMoney(\App\Models\CompanyReturn $r, \App\Models\Account $a): void
    {
        $this->safely(fn () => $this->ledger->post(now(), [
            ['account' => $a, 'debit' => $r->received, 'memo' => $r->return_no],
            ['account' => $this->coa->get('supplier_payable'), 'credit' => $r->received, 'supplier_id' => $r->supplier_id],
        ], ['type' => 'auto', 'source' => $r, 'event' => 'company_return.money', 'narration' => 'Money back from '.$r->supplier?->name.' — '.$r->return_no]));
    }

    public function expenseSaved(Expense $e): void
    {
        $this->safely(fn () => \Illuminate\Support\Facades\DB::transaction(function () use ($e) {
            // আগের তারিখেই উল্টায়: পুরনো মাসের খরচ বদলালে দুই মাসের হিসাব নষ্ট হয় না
            $this->ledger->reverseFor($e, 'expense.recorded', 'expense edited', sameDate: true);
            $this->ledger->post($e->expense_date ?? now(), [
                ['account' => $this->coa->forExpenseCategory($e->category), 'debit' => (float) $e->amount, 'memo' => $e->reference],
                ['account' => $e->account_id ? $e->account : $this->coa->forMethod($e->method, $e->branch_id), 'credit' => (float) $e->amount],
            ], ['type' => 'auto', 'source' => $e, 'event' => 'expense.recorded', 'narration' => trim($e->category?->name.' — '.($e->note ?? ''), ' —')]);
        }));
    }

    /**
     * স্টকের হিসাবি বদল (ফেজ ১১/১২): অ্যাডজাস্টমেন্ট আর গণনা → Inventory adjustment; ড্যামেজ → Damage & write-off।
     * (বিক্রি/পারচেজ আলাদা এন্ট্রিতে; প্রোডাক্ট ফর্মের হাতে-বদল শুরুর স্টক হতে পারে, তাই বইয়ে যায় না।)
     */
    public function stockMoved(\App\Models\StockMovement $m): void
    {
        if (! in_array($m->type, ['adjustment', 'count', 'damage', 'warranty'], true)) {
            return;
        }
        $this->safely(function () use ($m) {
            $cost = $m->unit_cost !== null ? (float) $m->unit_cost : (float) (CostResolver::unitCost($m->product_id) ?? 0);
            $value = round(abs($m->qty) * $cost, 2);
            if ($value <= 0) {
                return;
            }
            $other = $this->coa->get(in_array($m->type, ['damage', 'warranty'], true) ? 'damage_loss' : 'inventory_adjustment');
            $inv = $this->coa->get('inventory');
            [$dr, $cr] = $m->qty > 0 ? [$inv, $other] : [$other, $inv];
            $this->ledger->post(now(), [
                ['account' => $dr, 'debit' => $value, 'memo' => $m->product?->name],
                ['account' => $cr, 'credit' => $value],
            ], ['type' => 'auto', 'source' => $m, 'event' => 'stock.'.$m->type,
                'narration' => (\App\Models\StockMovement::TYPES[$m->type] ?? $m->type).': '.($m->qty > 0 ? '+' : '').$m->qty.' × '.$m->product?->name]);
        });
    }

    /**
     * Production (মডিউল production): কাঁচামাল আর তৈরি পণ্য দুটোই Inventory — শুধু মজুরি/অন্য খরচ পণ্যের দামে যোগ।
     * Dr Inventory / Cr ক্যাশ-বিকাশ-ব্যাংক (দেয়া হলে) বা Salaries payable (পরে দেবেন)।
     */
    public function productionMade(\App\Models\ProductionRun $r): void
    {
        $extra = round((float) $r->labour_cost + (float) $r->other_cost, 2);
        if ($extra <= 0) {
            return;
        }
        $this->safely(fn () => $this->ledger->post($r->made_on ?? now(), [
            ['account' => $this->coa->get('inventory'), 'debit' => $extra, 'memo' => $r->no],
            ['account' => $r->paid_from === 'unpaid' ? $this->coa->get('salary_payable') : $this->coa->forMethod($r->paid_from, $r->warehouse?->branch_id),
                'credit' => $extra, 'memo' => $r->worker],
        ], ['type' => 'auto', 'source' => $r, 'event' => 'production.made',
            'narration' => 'Production '.$r->no.': '.\App\Support\Qty::fmt($r->qty).' × '.$r->productLabel().' — wages & costs']));
    }

    public function expenseDeleted(Expense $e): void
    {
        $this->safely(fn () => $this->ledger->reverseFor($e, 'expense.recorded', 'expense deleted', sameDate: true));
    }
}
