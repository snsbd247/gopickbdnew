<?php

namespace App\Services\Returns;

use App\Models\DamageRecord;
use App\Models\Order;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\CostResolver;
use App\Services\Accounting\Ledger;
use App\Services\Inventory\StockService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * রিটার্ন ও ড্যামেজ (ফেজ ১২)।
 *
 * হিসাবের নিয়ম (ডেলিভারির এন্ট্রিতে বিক্রি আর COGS বইয়ে যায়):
 * - বিক্রি বইয়ে আছে (অর্ডার Delivered, আংশিক রিটার্ন): ভালো মাল ফেরত → Inventory ↑ / COGS ↓; টাকা ফেরত → Sales returns / ক্যাশ-বিকাশ;
 *   নষ্ট মাল → কিছু না (খরচ আগেই COGS-এ)।
 * - বিক্রি বইয়ে নেই (কুরিয়ার RTO, বা অর্ডার Returned করায় ডেলিভারির এন্ট্রি উল্টে গেছে): ভালো মাল → শুধু স্টক;
 *   নষ্ট মাল → Damage & write-off / Inventory; অগ্রিম ফেরত → Customer advances / ক্যাশ-বিকাশ।
 */
class ReturnService
{
    public function __construct(private StockService $stock, private ChartOfAccounts $coa) {}

    public static function windowDays(): int
    {
        $v = app(SettingsRepository::class)->get('general.returns_window'); // Settings → General → Returns

        return $v === null || $v === '' ? 7 : max(0, (int) $v);
    }

    /** @return array<int, int> order_item_id => আর কতটা ফেরত নেয়া যায় */
    public function returnable(Order $o): array
    {
        $taken = ReturnItem::whereHas('request', fn ($q) => $q->where('order_id', $o->id)->whereNotIn('status', ['rejected', 'cancelled']))
            ->selectRaw('order_item_id, sum(qty) q')->groupBy('order_item_id')->pluck('q', 'order_item_id');
        $out = [];
        foreach ($o->items as $i) {
            $left = \App\Support\Qty::of($i->qty - (float) ($taken[$i->id] ?? 0));
            if ($left > 0.0005) {
                $out[$i->id] = $left;
            }
        }

        return $out;
    }

    /** কাস্টমার নিজে অনুরোধ করতে পারবে কিনা (ডেলিভারির পর নির্দিষ্ট দিনের মধ্যে) */
    public function customerCanRequest(Order $o): bool
    {
        return Modules::enabled('returns') && self::windowDays() > 0
            && in_array($o->status, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true)
            && $o->delivered_at && $o->delivered_at->copy()->addDays(self::windowDays())->endOfDay()->isFuture()
            && $this->returnable($o) !== [];
    }

    /**
     * @param  array<int, array{order_item_id:int, qty:int}>  $lines
     */
    public function create(Order $o, array $lines, string $reason, ?string $note = null, array $photos = [], string $via = 'admin', string $type = 'customer', ?User $by = null): ReturnRequest
    {
        return DB::transaction(function () use ($o, $lines, $reason, $note, $photos, $via, $type, $by) {
            $o = Order::with('items')->lockForUpdate()->findOrFail($o->id);
            $left = $this->returnable($o);
            $items = [];
            foreach ($lines as $l) {
                $id = (int) ($l['order_item_id'] ?? 0);
                $qty = \App\Support\Qty::of($l['qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                if (! isset($left[$id]) || $qty > $left[$id] + 0.0005) {
                    throw new RuntimeException('One of the items cannot be returned in that quantity.');
                }
                // একই লাইন দুবার এলে এক লাইনে যোগ, আর বাকি পরিমাণ থেকে বাদ (নইলে দুবারে কেনার বেশি ফেরত নেয়া যেত)
                $left[$id] = \App\Support\Qty::of($left[$id] - $qty);
                $items[$id] = [$o->items->firstWhere('id', $id), \App\Support\Qty::of(($items[$id][1] ?? 0) + $qty)];
            }
            if (! $items) {
                throw new RuntimeException('Choose at least one item to return.');
            }
            $r = ReturnRequest::create([
                'return_no' => ReturnRequest::nextNumber(), 'order_id' => $o->id, 'customer_id' => $o->customer_id, 'type' => $type,
                'status' => $via === 'customer' ? 'requested' : 'approved', 'reason' => array_key_exists($reason, ReturnRequest::REASONS) ? $reason : 'other',
                'reason_note' => $note, 'photos' => $photos ?: null, 'requested_via' => $via,
                'approved_by' => $via === 'customer' ? null : $by?->id, 'approved_at' => $via === 'customer' ? null : now(),
            ]);
            foreach ($items as [$oi, $qty]) {
                $r->items()->create([
                    'order_item_id' => $oi->id, 'product_id' => $oi->product_id, 'product_variant_id' => $oi->product_variant_id,
                    'product_name' => $oi->product_name.($oi->variant_label ? ' — '.$oi->variant_label : ''), 'qty' => $qty,
                    'unit_price' => $oi->unit_price, 'unit_cost' => $oi->unit_cost ?? CostResolver::unitCost($oi->product_id),
                ]);
            }

            return $r->load('items');
        });
    }

    /** অর্ডার "Returned" হলে (কুরিয়ার থেকে ফেরত বা ডেলিভারির পর পুরো রিটার্ন) — নিজে থেকে রিটার্ন তৈরি, মাল গ্রহণের অপেক্ষায় */
    public function fromOrderReturned(Order $o, ?string $from): ?ReturnRequest
    {
        // আগে আংশিক রিটার্ন থাকলে বাকি মালের জন্য রিটার্ন (নইলে বাকি মাল কখনো স্টকে ফেরে না)
        $left = $this->returnable($o->loadMissing('items'));
        if ($left === []) {
            return null;
        }
        $wasDelivered = in_array($from, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true);
        $lines = collect($left)->map(fn ($qty, $id) => ['order_item_id' => $id, 'qty' => $qty])->values()->all();

        return $this->create($o, $lines, $wasDelivered ? 'other' : 'refused', 'Order marked Returned', [], 'system', $wasDelivered ? 'customer' : 'courier_rto');
    }

    public function approve(ReturnRequest $r, ?User $by = null): ReturnRequest
    {
        $this->expect($r, ['requested']);
        $r->update(['status' => 'approved', 'approved_by' => $by?->id, 'approved_at' => now()]);

        return $r;
    }

    public function reject(ReturnRequest $r, ?string $note = null, ?User $by = null): ReturnRequest
    {
        $this->expect($r, ['requested', 'approved']);
        $r->update(['status' => 'rejected', 'admin_note' => $note, 'approved_by' => $by?->id]);

        return $r;
    }

    /**
     * মাল হাতে পাওয়া + QC। $conditions: return_item_id => restock|damaged|repair|supplier
     */
    public function receive(ReturnRequest $r, int $warehouseId, array $conditions, ?User $by = null): ReturnRequest
    {
        return DB::transaction(function () use ($r, $warehouseId, $conditions, $by) {
            $r = ReturnRequest::with(['items', 'order'])->lockForUpdate()->findOrFail($r->id);
            $this->expect($r, ['approved', 'requested']);
            $recognized = $r->order && in_array($r->order->status, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true);
            $r->update(['status' => 'received', 'warehouse_id' => $warehouseId, 'received_by' => $by?->id, 'received_at' => now(), 'revenue_recognized' => $recognized]);

            foreach ($r->items as $item) {
                $c = $conditions[$item->id] ?? 'restock';
                if (! array_key_exists($c, ReturnItem::CONDITIONS) || $c === 'pending') {
                    $c = 'restock';
                }
                $item->update(['condition' => $c]);
                if ($item->order_item_id) { // সিরিয়াল (মডিউল serials): ফেরত পিস QC অনুযায়ী স্টকে / নষ্ট / সাপ্লায়ারে
                    app(\App\Services\Serial\Serials::class)->returnItem($item->order_item_id, (float) $item->qty, $c, $warehouseId, $r);
                }
                // ভেন্ডরের মাল ফেরত (ফেজ ১৫): ডেলিভারির পর হলে ভেন্ডরের আয় থেকে উল্টো লাইন
                if ($recognized && $item->order_item_id && ($oi = \App\Models\OrderItem::find($item->order_item_id))?->vendor_id) {
                    app(\App\Services\Marketplace\VendorService::class)->reverseItem($oi, \App\Support\Qty::of($item->qty), $r->return_no);
                }
                $value = round($item->qty * (float) ($item->unit_cost ?? 0), 2);

                if ($c === 'restock') {
                    if ($item->product_id) {
                        $this->stock->move($item->product_id, $item->product_variant_id, $warehouseId, $item->qty, 'return', $item,
                            $item->unit_cost !== null ? (float) $item->unit_cost : null, $r->return_no);
                    }
                    if ($recognized) { // খরচ COGS থেকে ফেরত
                        $this->post($item, 'return.restock', $r->return_no.' — '.$item->product_name.' back in stock', [
                            ['account' => $this->coa->get('inventory'), 'debit' => $value], ['account' => $this->coa->get('cogs'), 'credit' => $value],
                        ]);
                    }
                    continue;
                }
                if (! $item->product_id) {
                    continue;
                }
                $d = DamageRecord::create([
                    'damage_no' => DamageRecord::nextNumber(), 'product_id' => $item->product_id, 'product_variant_id' => $item->product_variant_id,
                    'warehouse_id' => $warehouseId, 'qty' => $item->qty, 'unit_cost' => $item->unit_cost ?? 0, 'source' => 'return',
                    'return_item_id' => $item->id, 'reason' => 'customer_return', 'note' => $r->return_no.' — '.(ReturnRequest::REASONS[$r->reason] ?? ''),
                    'status' => match ($c) { 'repair' => 'repair', 'supplier' => 'to_supplier', default => 'written_off' }, 'created_by' => $by?->id,
                ]);
                if (! $recognized) { // বিক্রি হয়নি — মাল এখনো Inventory-তে ধরা আছে, তাই ক্ষতি লেখা
                    $this->post($d, 'damage.recorded', $d->damage_no.' — damaged return '.$item->product_name, [
                        ['account' => $this->coa->get('damage_loss'), 'debit' => $value], ['account' => $this->coa->get('inventory'), 'credit' => $value],
                    ]);
                }
            }

            return $r->fresh('items');
        });
    }

    /** টাকা ফেরত (বা বদলে দেয়া) দিয়ে শেষ */
    public function complete(ReturnRequest $r, string $method, float $amount = 0, ?int $accountId = null, ?string $reference = null, ?int $exchangeOrderId = null, ?int $posSessionId = null): ReturnRequest
    {
        return DB::transaction(function () use ($r, $method, $amount, $accountId, $reference, $exchangeOrderId, $posSessionId) {
            $r = ReturnRequest::with(['items', 'order'])->lockForUpdate()->findOrFail($r->id);
            $this->expect($r, ['received']);
            if (! array_key_exists($method, ReturnRequest::REFUND_METHODS)) {
                throw new RuntimeException('Choose how the customer gets the money back.');
            }
            if ($method === 'wallet' && ! Modules::enabled('wallet')) {
                throw new RuntimeException('The wallet module is not switched on.');
            }
            $amount = in_array($method, ['none', 'exchange'], true) ? 0.0 : round($amount, 2);
            // এক অর্ডারের সব রিটার্ন মিলিয়ে ফেরত ≤ অর্ডারের মোট (অর্ডারের row lock — একসাথে দুই রিটার্ন শেষ করলেও)
            if ($r->order_id) {
                Order::withoutGlobalScope('branch')->whereKey($r->order_id)->lockForUpdate()->first();
            }
            $refunded = $r->order_id ? (float) ReturnRequest::where('order_id', $r->order_id)->whereKeyNot($r->id)
                ->where('status', 'completed')->lockForUpdate()->sum('refund_amount') : 0.0; // lock-সহ = সর্বশেষ commit করা
            $max = round(max(0, (float) ($r->order?->total ?? 0) - $refunded), 2);
            $got = self::receivedFor($r);
            if ($amount > 0 && $amount <= $max + 0.009 && $amount > round(max(0, $got - $refunded), 2) + 0.009) {
                throw new RuntimeException('The customer has paid only ৳'.number_format($got, 2).' for this order'.($refunded > 0 ? ' and ৳'.number_format($refunded, 2).' is already refunded' : '').', so you cannot refund more than ৳'.number_format(max(0, $got - $refunded), 2).'. Choose "No refund" to only reduce the due.');
            }
            if ($amount < 0 || $amount > $max + 0.009) {
                throw new RuntimeException($refunded > 0
                    ? 'Refund cannot be more than what is left of the order total (৳'.number_format($max, 2).' left; ৳'.number_format($refunded, 2).' already refunded).'
                    : 'Refund cannot be more than the order total (৳'.number_format($max).').');
            }
            $account = null;
            if ($amount > 0 && $method !== 'wallet') {
                $account = $accountId ? \App\Models\Account::find($accountId) : $this->coa->forMethod($method, $r->order?->branch_id);
                $this->post($r, 'return.refund', $r->return_no.' refund — order '.$r->order?->order_no, [
                    ['account' => $this->coa->get($r->revenue_recognized ? 'sales_returns' : 'customer_advance'), 'debit' => $amount, 'customer_id' => $r->customer_id],
                    ['account' => $account, 'credit' => $amount, 'memo' => $reference],
                ]);
            }
            // ক্যাশ ফেরত কাউন্টারের ড্রয়ার থেকে: শিফটের হিসাবে বাদ যায় (নইলে শিফট "short" দেখায়)
            $drawer = $amount > 0 && $method === 'cash' && $posSessionId ? \App\Models\PosSession::whereKey($posSessionId)->whereNull('closed_at')->lockForUpdate()->value('id') : null;
            if ($amount > 0 && $method === 'cash' && $posSessionId && ! $drawer) {
                throw new RuntimeException('That shift is already closed. Choose an open shift or leave it empty.');
            }
            if ($r->revenue_recognized && $method !== 'exchange' && ($credit = round($r->creditValue() - $amount, 2)) > 0) {
                app(AutoPoster::class)->returnCredited($r, $credit); // ধারের বিল: ফেরত মালের দাম বাকি থেকে কমে
            }
            $r->update([
                'pos_session_id' => $drawer, 'status' => 'completed', 'refund_method' => $method, 'refund_amount' => $amount, 'refund_account_id' => $account?->id,
                'refund_reference' => $reference, 'exchange_order_id' => $exchangeOrderId, 'completed_at' => now(),
            ]);
            if ($method === 'wallet' && $amount > 0 && class_exists(\App\Services\Wallet\WalletService::class)) {
                app(\App\Services\Wallet\WalletService::class)->creditRefund($r, $amount);
            }

            return $r;
        });
    }

    /**
     * এই অর্ডারে কাস্টমারের কাছ থেকে পাওয়া টাকা — এর বেশি ফেরত নয়।
     * কাউন্টারের বিল: নেয়া টাকা + ওয়ালেট। কুরিয়ার থেকে ফেরত (না নেয়া): অগ্রিম + সেটেল হওয়া COD। অনলাইনের ডেলিভারি হওয়া অর্ডার: পুরো দাম দিয়েই মাল নিয়েছেন।
     */
    public static function receivedFor(ReturnRequest $r): float
    {
        $o = $r->order;
        if (! $o) {
            return 0.0;
        }
        $pays = (float) $o->orderPayments()->where('method', '!=', 'wallet')->sum('amount');
        if ($o->isCounterSale()) {
            return round(max((float) $o->advance_paid, $pays + (float) $o->wallet_used), 2);
        }
        if ($r->type === 'courier_rto') {
            return round((float) $o->advance_paid + $pays + (float) $o->shipments()->where('cod_settled', true)->sum('cod_amount'), 2);
        }

        return round((float) $o->total, 2);
    }

    /**
     * ফর্মে আগে থেকে বসানো ফেরতের অঙ্ক: মালের দাম (ছাড় বাদে), তবে পাওয়া টাকার বেশি নয়।
     * দোকানের বাকির বিলে আগে বাকি কমে: রাখা মালের দামের চেয়ে বেশি যা দিয়েছেন, শুধু সেটুকু (স্টাফ চাইলে বদলাতে পারেন)।
     */
    public static function suggestedRefund(ReturnRequest $r): float
    {
        $done = (float) ReturnRequest::where('order_id', $r->order_id)->whereKeyNot($r->id)->where('status', 'completed')->sum('refund_amount');

        $received = self::receivedFor($r);
        $most = min($r->creditValue(), $received - $done);
        if ($r->order?->isCounterSale()) {
            $others = (float) DB::query()->fromSub(\App\Models\Order::returnCreditSql($r->order_id, $r->id), 'rc')->value('credit');
            $most = min($most, $received - max(0, (float) $r->order->total - $others - $r->creditValue()));
        }

        return round(max(0, $most), 2);
    }

    public function cancel(ReturnRequest $r): ReturnRequest
    {
        $this->expect($r, ['requested', 'approved']);
        $r->update(['status' => 'cancelled']);

        return $r;
    }

    // ---- গুদামের ড্যামেজ ----

    public function recordDamage(int $productId, ?int $variantId, int $warehouseId, float $qty, string $reason, ?string $note = null, ?string $photo = null, string $status = 'written_off', ?User $by = null, ?int $batchId = null): DamageRecord
    {
        return DB::transaction(function () use ($productId, $variantId, $warehouseId, $qty, $reason, $note, $photo, $status, $by, $batchId) {
            if ($qty <= 0) {
                throw new RuntimeException('Quantity must be at least 1.');
            }
            $cost = (float) (CostResolver::unitCost($productId) ?? 0);
            $d = DamageRecord::create([
                'damage_no' => DamageRecord::nextNumber(), 'product_id' => $productId, 'product_variant_id' => $variantId, 'warehouse_id' => $warehouseId,
                'qty' => $qty, 'unit_cost' => $cost, 'source' => 'warehouse', 'reason' => $reason, 'note' => $note, 'photo' => $photo,
                'status' => in_array($status, ['written_off', 'repair', 'to_supplier'], true) ? $status : 'written_off', 'created_by' => $by?->id,
            ]);
            // স্টক থেকে বাদ — লেজারে "damage" (হিসাবে Damage & write-off / Inventory, AutoPoster::stockMoved)
            $this->stock->adjust($productId, $variantId, $warehouseId, -$qty, $d->damage_no.' — '.(DamageRecord::REASONS[$reason] ?? $reason), 'damage', $d, $batchId);

            return $d;
        });
    }

    /** ক্ষতি কোন হিসাবে লেখা হয়েছিল: গুদামের/RTO ড্যামেজ → Damage & write-off; বিক্রির পরের রিটার্ন → COGS */
    private function lossAccount(DamageRecord $d): string
    {
        if ($d->source === 'warehouse') {
            return 'damage_loss';
        }
        $r = ReturnItem::find($d->return_item_id)?->request;

        return $r && $r->revenue_recognized ? 'cogs' : 'damage_loss';
    }

    /**
     * নিষ্পত্তি: repaired (আবার স্টকে) · returned_to_supplier (সাপ্লায়ার ক্রেডিট) · sold_clearance (কম দামে বিক্রি) · written_off
     */
    public function resolveDamage(DamageRecord $d, string $action, float $amount = 0, ?int $supplierId = null, ?int $accountId = null): DamageRecord
    {
        return DB::transaction(function () use ($d, $action, $amount, $supplierId, $accountId) {
            $d = DamageRecord::lockForUpdate()->findOrFail($d->id);
            if (in_array($d->status, ['returned_to_supplier', 'sold_clearance', 'repaired'], true)) {
                throw new RuntimeException('This damage is already settled.');
            }
            $loss = $this->coa->get($this->lossAccount($d));
            $amount = round(max(0, $amount), 2);

            switch ($action) {
                case 'repaired':
                    $this->stock->move($d->product_id, $d->product_variant_id, $d->warehouse_id, $d->qty, 'return', $d, (float) $d->unit_cost, $d->damage_no.' repaired');
                    $this->post($d, 'damage.repaired', $d->damage_no.' repaired — back in stock', [
                        ['account' => $this->coa->get('inventory'), 'debit' => $d->value()], ['account' => $loss, 'credit' => $d->value()],
                    ]);
                    $d->update(['status' => 'repaired', 'resolved_at' => now()]);
                    break;
                case 'returned_to_supplier':
                    if (! $supplierId) {
                        throw new RuntimeException('Choose the supplier.');
                    }
                    $this->post($d, 'damage.supplier', $d->damage_no.' returned to supplier', [
                        ['account' => $this->coa->get('supplier_payable'), 'debit' => $amount, 'supplier_id' => $supplierId, 'memo' => 'Supplier credit'],
                        ['account' => $loss, 'credit' => $amount],
                    ]);
                    $d->update(['status' => 'returned_to_supplier', 'supplier_id' => $supplierId, 'recovered' => $amount, 'resolved_at' => now()]);
                    break;
                case 'sold_clearance':
                    $acc = $accountId ? \App\Models\Account::find($accountId) : $this->coa->get('cash');
                    $this->post($d, 'damage.clearance', $d->damage_no.' sold as clearance', [
                        ['account' => $acc, 'debit' => $amount], ['account' => $loss, 'credit' => $amount],
                    ]);
                    $d->update(['status' => 'sold_clearance', 'recovered' => $amount, 'resolved_at' => now()]);
                    break;
                default:
                    $d->update(['status' => 'written_off', 'resolved_at' => now()]);
            }

            return $d;
        });
    }

    // ---- সাহায্যকারী ----

    private function expect(ReturnRequest $r, array $statuses): void
    {
        if (! in_array($r->status, $statuses, true)) {
            throw new RuntimeException('This return is '.(ReturnRequest::STATUSES[$r->status] ?? $r->status).' — that step is not possible now.');
        }
    }

    private function post(\Illuminate\Database\Eloquent\Model $source, string $event, string $narration, array $lines): void
    {
        if (! AutoPoster::on() || collect($lines)->sum(fn ($l) => (float) ($l['debit'] ?? 0)) <= 0) {
            return;
        }
        try {
            app(Ledger::class)->post(now(), $lines, ['type' => 'auto', 'source' => $source, 'event' => $event, 'narration' => $narration]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
