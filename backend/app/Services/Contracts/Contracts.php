<?php

namespace App\Services\Contracts;

use App\Filament\Support\CustomerPick;
use App\Jobs\SendShopSms;
use App\Models\Contract;
use App\Models\ContractBill;
use App\Models\Order;
use App\Models\RepairJob;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Garage\Garage;
use App\Services\Payments\CustomerPayments;
use App\Services\Sales\ServiceBill;
use App\Support\Brand;
use App\Support\Modules;
use App\Support\StaffBell;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * সার্ভিস চুক্তি ও মাসিক বিল (মডিউল contracts, plan.md §১৪.ঠ ১০)।
 *
 * fixed: প্রতি মেয়াদের শুরুতে (bill day) একটা বাকি ইনভয়েস (ServiceBill) — বাকি আর টাকা নেয়া Due book-এর নিয়মে।
 * garage: কোম্পানির গাড়ির প্রতিটা জব কার্ড নিজের বাকি ইনভয়েস (কোম্পানির নামে); মাস শেষে এক বিলে সবগুলোর তালিকা।
 *         তালিকার বিলে নতুন কোনো টাকা বসে না, তাই আয় দুবার হয় না।
 */
class Contracts
{
    public const MODULE = 'contracts';

    public function __construct(private ServiceBill $bills) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    /** @param  array{phone:string, name:string, address?:?string, kind:string, title:string, amount?:mixed, every_months?:mixed, bill_day?:mixed, starts_on:string, ends_on?:?string, sms_bill?:bool, terms?:?string, note?:?string, vehicle_ids?:int[]}  $d */
    public function save(?Contract $c, array $d, User $by): Contract
    {
        $kind = $c?->kind ?? (string) ($d['kind'] ?? 'fixed');
        if (! isset(Contract::KINDS[$kind]) || ($kind === 'garage' && ! Garage::on())) {
            throw new RuntimeException('Choose the kind of contract.');
        }
        $amount = round((float) ($d['amount'] ?? 0), 2);
        $from = CarbonImmutable::parse($d['starts_on']);
        $to = filled($d['ends_on'] ?? null) ? CarbonImmutable::parse($d['ends_on']) : null;
        if ($to && $to->lt($from)) {
            throw new RuntimeException('The end date is before the start date.');
        }
        if ($kind === 'fixed' && $amount <= 0) {
            throw new RuntimeException('Enter the amount of each bill.');
        }
        $day = max(1, min(28, (int) ($d['bill_day'] ?? 1)));
        $every = $kind === 'garage' ? 1 : (int) ($d['every_months'] ?? 1);
        if (! isset(Contract::EVERY[$every])) {
            throw new RuntimeException('Choose how often to bill.');
        }

        return DB::transaction(function () use ($c, $d, $by, $kind, $amount, $from, $to, $day, $every) {
            $data = ['title' => mb_substr(trim($d['title']), 0, 200), 'amount' => $kind === 'garage' ? 0 : $amount, 'every_months' => $every, 'bill_day' => $day, 'starts_on' => $from, 'ends_on' => $to,
                'sms_bill' => (bool) ($d['sms_bill'] ?? false), 'terms' => $d['terms'] ?? null, 'note' => $d['note'] ?? null];
            if ($c) {
                $c = Contract::lockForUpdate()->findOrFail($c->id);
                if ($c->bills()->exists() && ! $c->starts_on->eq($from)) {
                    throw new RuntimeException('Bills were already made, so the start date cannot change.');
                }
                $new = ! $c->bills()->exists() || $c->bill_day !== $day;
                $back = (bool) ($d['backfill'] ?? false);
                $c->fill($data);
                if ($new && $c->status !== 'ended') {
                    $c->next_bill_on = $this->firstBill($c, $c->bills()->first(), $back);
                }
                if ($c->status === 'ended' && (! $to || $to->gte(today()))) {
                    $c->status = 'active'; // মেয়াদ বাড়ালে আবার চালু
                    $c->next_bill_on = $this->firstBill($c, $c->bills()->first(), $back);
                }
                $c->save();
            } else {
                $last = Contract::lockForUpdate()->orderByDesc('id')->value('contract_no');
                $c = new Contract($data + ['contract_no' => 'CT-'.str_pad((string) ($last ? (int) substr($last, 3) + 1 : 1), 5, '0', STR_PAD_LEFT), 'customer_id' => CustomerPick::save($d)->id, 'kind' => $kind, 'created_by' => $by->id]);
                $c->next_bill_on = $this->firstBill($c, null, (bool) ($d['backfill'] ?? false));
                $c->save();
            }
            if ($kind === 'garage' && array_key_exists('vehicle_ids', $d)) {
                $ids = array_map('intval', $d['vehicle_ids'] ?? []);
                if ($busy = Vehicle::whereKey($ids)->whereNotNull('contract_id')->where('contract_id', '!=', $c->id)->whereHas('contract', fn ($q) => $q->where('status', '!=', 'ended'))->first()) {
                    throw new RuntimeException($busy->plate.' is already in another contract.');
                }
                Vehicle::where('contract_id', $c->id)->whereNotIn('id', $ids)->update(['contract_id' => null]);
                Vehicle::whereKey($ids)->update(['contract_id' => $c->id, 'customer_id' => $c->customer_id]);
            }

            return $c;
        });
    }

    /**
     * পরের বিলের দিন।
     * fixed: মেয়াদের শুরুতে (starts_on-এর দিন বা তার পরের bill day)। garage: মাস পার হওয়ার পর, পরের bill day।
     * পুরনো চুক্তি তুললে পেছনের বিল হয় না, যদি না বলা হয় ($back)।
     */
    private function firstBill(Contract $c, ?ContractBill $last, bool $back): CarbonImmutable
    {
        $from = $last ? CarbonImmutable::parse($last->period_to)->addDay() : CarbonImmutable::parse($c->starts_on);
        $from = ! $back && $from->isPast() ? CarbonImmutable::today() : $from;
        $d = $from->day($c->bill_day);

        return $d->lt($from) || ($c->kind === 'garage' && $d->lte($from)) ? $d->addMonthNoOverflow() : $d;
    }

    /** একটা মেয়াদের বিল (next_bill_on-এর)। $now: garage-এর আজ পর্যন্ত কার্ডের বিল এখনই। null = বানানোর কিছু নেই */
    public function billNext(Contract $c, ?User $by = null, bool $now = false): ?ContractBill
    {
        $bill = DB::transaction(function () use ($c, $by, $now) {
            $c = Contract::lockForUpdate()->findOrFail($c->id);
            $now = $now && $c->kind === 'garage';
            if (! $now && ($c->status !== 'active' || ! $c->next_bill_on)) {
                return null;
            }
            $on = $now ? CarbonImmutable::tomorrow() : CarbonImmutable::parse($c->next_bill_on);
            $end = $c->ends_on ? CarbonImmutable::parse($c->ends_on) : null;
            $prev = $c->bills()->first();
            if ($c->kind === 'fixed') {
                if ($end && $on->gt($end)) {
                    $c->update(['status' => 'ended', 'next_bill_on' => null]);

                    return null;
                }
                [$from, $to, $next] = [$on, $on->addMonthsNoOverflow($c->every_months)->subDay(), $on->addMonthsNoOverflow($c->every_months)];
                $to = $end && $to->gt($end) ? $end : $to;
                $o = $this->bills->make('contract', $c->customer, [['name' => $c->title.' ('.$from->format('j M Y').' – '.$to->format('j M Y').')', 'amount' => $c->amount]],
                    ['note' => 'Contract '.$c->contract_no, 'warehouse_id' => $c->warehouse_id], $by);
                [$ids, $sum] = [[$o->id], (float) $o->total];
            } else {
                $from = $prev ? CarbonImmutable::parse($prev->period_to)->addDay() : CarbonImmutable::parse($c->starts_on);
                $to = $on->subDay();
                $next = $on->addMonthNoOverflow();
                if ($from->gt($to)) { // আজ পর্যন্ত বিল হয়ে গেছে ("Bill now") — নিয়মিত তারিখ এগোয়, নইলে আর কখনো বিল হতো না
                    if (! $now) {
                        $over = $end && $to->gte($end);
                        $c->update(['next_bill_on' => $over ? null : $next, 'status' => $over && $end->lt(today()) ? 'ended' : 'active']);
                    }

                    return null;
                }
                // এই দিন পর্যন্ত বিল হওয়া কার্ড, যেগুলো আগের কোনো বিলে নেই
                $used = $c->bills()->get()->pluck('order_ids')->flatten()->all();
                $orders = Order::withoutGlobalScope('branch')->whereIn('id', RepairJob::whereHas('card', fn ($q) => $q->where('contract_id', $c->id))->whereNotNull('order_id')->select('order_id'))
                    ->where('created_at', '<', $on)->whereNotIn('id', $used)->orderBy('id')->get();
                [$ids, $sum] = [$orders->modelKeys(), round((float) $orders->sum('total'), 2)];
            }
            $bill = null;
            if ($ids) {
                $last = ContractBill::lockForUpdate()->orderByDesc('id')->value('bill_no');
                $bill = $c->bills()->create(['bill_no' => 'CB-'.str_pad((string) ($last ? (int) substr($last, 3) + 1 : 1), 5, '0', STR_PAD_LEFT), 'period_from' => $from, 'period_to' => $to, 'amount' => $sum, 'order_ids' => $ids]);
            }
            if ($now) {
                return $bill; // পরের নিয়মিত বিলের দিন বদলায় না
            }
            $over = $end && ($c->kind === 'garage' ? $to->gte($end) : $next->gt($end));
            $c->update(['next_bill_on' => $over ? null : $next, 'status' => $over && $end->lt(today()) ? 'ended' : 'active']);

            return $bill;
        });
        if ($bill && $bill->contract->sms_bill && ($due = $bill->due()) > 0) {
            SendShopSms::dispatch($bill->contract->customer->phone, Brand::name().': your bill '.$bill->bill_no.' for '.$bill->contract->title.' ('.$bill->period().') is Tk '.number_format($due, $due == floor($due) ? 0 : 2).'. Please pay at your earliest. Thank you.', 'contract_bill');
        }

        return $bill;
    }

    /** contracts:bill (রোজ সকালে): আজ পর্যন্ত পাওনা সব বিল + মেয়াদ শেষের সতর্কতা @return int */
    public function run(): int
    {
        if (! self::on()) {
            return 0;
        }
        $n = 0;
        foreach (Contract::where('status', 'active')->whereNotNull('next_bill_on')->whereDate('next_bill_on', '<=', today())->get() as $c) {
            for ($i = 0; $i < 24 && $c->status === 'active' && $c->next_bill_on?->lte(today()); $i++) { // কয়েকদিন cron বন্ধ থাকলেও বাদ পড়ে না
                $bill = rescue(fn () => $this->billNext($c), false, report: true);
                if ($bill === false) {
                    break;
                }
                $n += $bill ? 1 : 0;
                $c->refresh();
            }
        }
        Contract::where('status', 'active')->whereNull('next_bill_on')->whereDate('ends_on', '<', today())->update(['status' => 'ended']);
        foreach (Contract::with('customer')->where('status', 'active')->whereDate('ends_on', '<=', today()->addDays(Contract::WARN_DAYS))->get() as $c) {
            if (! $c->warned_for?->eq($c->ends_on)) {
                $c->update(['warned_for' => $c->ends_on]);
                StaffBell::ring('contracts', 'Contract ends on '.$c->ends_on->format('j M Y'), $c->contract_no.' · '.$c->customer->name.' · '.$c->title, \App\Filament\Resources\ContractResource::getUrl('view', ['record' => $c->id], panel: 'admin'), 'heroicon-o-document-check');
            }
        }

        return $n;
    }

    /** বিলের টাকা: ভেতরের ইনভয়েসগুলোতে, পুরনোটা আগে */
    public function pay(ContractBill $bill, float $amount, string $method, ?string $reference, User $by): float
    {
        $amount = round($amount, 2);

        return DB::transaction(function () use ($bill, $amount, $method, $reference, $by) {
            $due = $bill->due();
            if ($amount <= 0 || $amount > $due + 0.009) {
                throw new RuntimeException($due > 0 ? 'Enter an amount up to Tk '.number_format($due, 2).'.' : 'This bill has no due.');
            }
            $left = $amount;
            foreach ($bill->orders() as $o) {
                $take = min($left, $o->status === Order::DELIVERED ? max(0, round($o->posDue(), 2)) : 0);
                if ($take > 0) {
                    app(CustomerPayments::class)->receiveOnInvoice($o, $take, $method, $reference, $bill->bill_no, $by);
                    $left = round($left - $take, 2);
                }
            }

            return $amount;
        });
    }

    public function setStatus(Contract $c, string $to): void
    {
        DB::transaction(function () use ($c, $to) {
            $c = Contract::lockForUpdate()->findOrFail($c->id);
            if ($c->status === 'ended' || ! isset(Contract::STATES[$to])) {
                throw new RuntimeException('This contract has ended. Change its end date to start it again.');
            }
            $next = $c->next_bill_on;
            if ($to === 'active' && $c->status === 'paused' && $next && $c->kind === 'fixed') {
                while ($next->lt(today())) { // বন্ধ থাকা সময়ের বিল হয় না
                    $next = $next->copy()->addMonthsNoOverflow($c->every_months);
                }
            }
            $c->update(['status' => $to, 'next_bill_on' => $to === 'ended' && $c->kind === 'fixed' ? null : $next] + ($to === 'ended' ? ['ends_on' => $c->ends_on && $c->ends_on->lt(today()) ? $c->ends_on : today()] : []));
        });
    }

    /** গাড়ির চালু কোম্পানি-চুক্তি (জব কার্ড এর নামে বিল হয়) */
    public static function forVehicle(Vehicle $v): ?Contract
    {
        $c = self::on() && $v->contract_id ? Contract::with('customer')->find($v->contract_id) : null;

        return $c && $c->kind === 'garage' && $c->status === 'active' && $c->starts_on->lte(today()) && (! $c->ends_on || $c->ends_on->gte(today())) ? $c : null;
    }
}
