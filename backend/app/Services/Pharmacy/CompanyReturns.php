<?php

namespace App\Services\Pharmacy;

use App\Models\Account;
use App\Models\CompanyReturn;
use App\Models\DamageRecord;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Returns\ReturnService;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * মেয়াদের আগে (বা পরে) কোম্পানিকে ফেরত। প্রতিটা ব্যাচ একটা damage record (স্টক আর হিসাব সেখানেই),
 * নিষ্পত্তি হলে যতটা পাওয়া গেল ক্ষতি ততটা কমে।
 */
class CompanyReturns
{
    /** ফেরতের তালিকা: এত দিনের মধ্যে মেয়াদ শেষ (পেরোনোসহ), এখনো স্টকে */
    public function due(int $days): Builder
    {
        return ProductBatch::query()->where('qty_left', '>', 0)->whereNotNull('expiry_date')->where('expiry_date', '<=', today()->addDays($days)->toDateString())
            ->whereIn('product_id', \App\Models\Medicine::select('product_id'));
    }

    /** @param array<int, float|string> $qty product_batch_id => কয়টা (পিস) */
    public function create(int $supplierId, array $qty, ?string $note, User $by): CompanyReturn
    {
        return DB::transaction(function () use ($supplierId, $qty, $note, $by) {
            $batches = ProductBatch::with('product')->whereIn('id', array_keys($qty))->lockForUpdate()->get(); // শাখার স্টাফ শুধু নিজের গুদাম পায়
            $pick = $batches->map(fn ($b) => [$b, Qty::of($qty[$b->id] ?? 0)])->filter(fn ($r) => $r[1] > 0);
            if ($pick->isEmpty()) {
                throw new RuntimeException('Choose at least one batch.');
            }
            if ($pick->pluck('0.warehouse_id')->unique()->count() > 1) {
                throw new RuntimeException('Choose batches from one warehouse at a time.');
            }
            $r = CompanyReturn::create(['return_no' => CompanyReturn::nextNumber(), 'supplier_id' => $supplierId, 'warehouse_id' => $pick->first()[0]->warehouse_id, 'value' => 0,
                'sent_on' => today()->toDateString(), 'note' => $note ? mb_substr(trim($note), 0, 300) : null, 'created_by' => $by->id]);
            $value = 0.0;
            foreach ($pick as [$b, $n]) {
                if ($n > $b->qty_left + 0.0005) {
                    throw new RuntimeException($b->product?->name.' ('.$b->batch_no.'): only '.Qty::fmt($b->qty_left).' left.');
                }
                $d = app(ReturnService::class)->recordDamage($b->product_id, $b->product_variant_id, $b->warehouse_id, $n, 'expired', 'Company return '.$r->return_no, null, 'to_supplier', $by, $b->id);
                $d->forceFill(['company_return_id' => $r->id, 'supplier_id' => $supplierId, 'batch_no' => $b->batch_no, 'expiry_date' => $b->expiry_date])->save();
                $value += $d->value();
            }
            $r->update(['value' => round($value, 2)]);

            return $r;
        });
    }

    /** কোম্পানি কত দিল: money = টাকা হাতে; bill = আমাদের বাকি থেকে কাটা; none = কিছুই না */
    public function settle(CompanyReturn $r, string $as, float $amount, ?int $accountId = null): CompanyReturn
    {
        return DB::transaction(function () use ($r, $as, $amount, $accountId) {
            $r = CompanyReturn::lockForUpdate()->findOrFail($r->id);
            if ($r->status !== CompanyReturn::SENT) {
                throw new RuntimeException('This return is already settled.');
            }
            if (! isset(CompanyReturn::AS[$as])) {
                throw new RuntimeException('Choose what the company gave.');
            }
            $amount = $as === 'none' ? 0.0 : round($amount, 2);
            if ($as !== 'none' && $amount <= 0) {
                throw new RuntimeException('Enter the amount.');
            }
            $account = $as === 'money' ? Account::whereKey($accountId)->where('is_cash_bank', true)->first() : null;
            if ($as === 'money' && ! $account) {
                throw new RuntimeException('Choose where the money went.');
            }
            if ($as === 'bill') {
                $this->offBill($r->supplier_id, $amount);
            }
            // লাইন ধরে ভাগ: দামের অনুপাতে, শেষ লাইনে বাকিটুকু
            $lines = DamageRecord::withoutGlobalScopes()->where('company_return_id', $r->id)->orderBy('id')->get();
            $left = $amount;
            foreach ($lines as $k => $d) {
                $part = $k === $lines->count() - 1 ? $left : ($r->value > 0 ? min($left, round($amount * $d->value() / $r->value, 2)) : 0.0);
                $left = round($left - $part, 2);
                app(ReturnService::class)->resolveDamage($d, 'returned_to_supplier', $part, $r->supplier_id);
            }
            $r->update(['status' => CompanyReturn::SETTLED, 'settled_as' => $as, 'received' => $amount, 'account_id' => $account?->id, 'settled_on' => today()->toDateString()]);
            if ($account) {
                app(AutoPoster::class)->companyReturnMoney($r->load('supplier'), $account);
            }

            return $r;
        });
    }

    /** সাপ্লায়ারের পুরনো বাকি বিল থেকে আগে কাটা; বাকির বেশি হলে টাকায় নিতে হয় */
    private function offBill(int $supplierId, float $amount): void
    {
        $open = Purchase::withoutGlobalScope('branch')->where('supplier_id', $supplierId)->where('status', Purchase::RECEIVED)->orderBy('purchase_date')->orderBy('id')->lockForUpdate()->get()->filter(fn (Purchase $p) => $p->due() > 0);
        $due = round($open->sum(fn ($p) => $p->due()), 2);
        if ($amount > $due + 0.009) {
            throw new RuntimeException('We owe this supplier '.number_format($due, 2).'. Enter that much or less, or choose Money back. If they gave new goods, enter them as a purchase first.');
        }
        foreach ($open as $p) {
            if ($amount <= 0) {
                break;
            }
            $cut = min($amount, round($p->due(), 2));
            $p->forceFill(['returned_amount' => round((float) $p->returned_amount + $cut, 2)])->save();
            $amount = round($amount - $cut, 2);
        }
    }
}
