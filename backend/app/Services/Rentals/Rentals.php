<?php

namespace App\Services\Rentals;

use App\Filament\Resources\RentalResource;
use App\Filament\Support\CustomerPick;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\Vat;
use App\Services\Payments\CustomerPayments;
use App\Services\Sales\ServiceBill;
use App\Support\Modules;
use App\Support\StaffBell;
use App\Sync\Node;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * জিনিস ভাড়া দেয়া (মডিউল rentals, plan.md §১৪.ঠ ২০): বুকিং → জামানত → দেয়া (ভাড়ার বিল) → ফেরত (দেরি আর ক্ষতির বিল, জামানত ফেরত)।
 * একই জিনিস একই সময়ে যতটা আছে তার বেশি বুক হয় না; সময় পেরিয়েও না ফেরা জিনিস এখনো বাইরে ধরা হয়।
 */
class Rentals
{
    public const MODULE = 'rentals';

    public function __construct(private ServiceBill $bills, private CustomerPayments $payments, private AutoPoster $poster) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! Node::isLocal();
    }

    /** কয় দিন বা ঘণ্টা (ভাঙা অংশ পুরো ধরা হয়) */
    public static function units(CarbonInterface $from, CarbonInterface $to, string $unit): int
    {
        return max(1, (int) ceil($from->diffInMinutes($to) / ($unit === 'hour' ? 60 : 1440)));
    }

    /** এই সময়ে নেয়া/বুক করা লাইন @return Collection<int, object{rental_item_id:int, qty:int, from:string, to:string}> */
    private function busy(CarbonInterface $from, CarbonInterface $to, ?array $items = null, ?int $except = null): Collection
    {
        // না ফেরা জিনিস আজকের দিনের জন্য ব্যস্ত ধরা হয়; ফেরার দিন জানা নেই, তাই পরের দিনের বুকিং আটকায় না
        $hold = now()->endOfDay()->format('Y-m-d H:i:s');

        return DB::table('rental_lines as l')->join('rentals as r', 'r.id', '=', 'l.rental_id')->join('customers as c', 'c.id', '=', 'r.customer_id')->whereIn('r.status', ['booked', 'out'])->where('r.starts_at', '<', $to->format('Y-m-d H:i:s'))
            ->where(fn ($q) => $q->where('r.ends_at', '>', $from->format('Y-m-d H:i:s'))->when($from->lt(now()->endOfDay()), fn ($w) => $w->orWhere(fn ($o) => $o->where('r.status', 'out')->where('r.ends_at', '<', now()))))
            ->when($items !== null, fn ($q) => $q->whereIn('l.rental_item_id', $items))->when($except, fn ($q) => $q->where('r.id', '!=', $except))
            ->selectRaw("l.rental_item_id, l.qty, r.id, r.rental_no, c.name customer, r.starts_at `from`, case when r.status = 'out' and r.ends_at < ? then ? else r.ends_at end `to`", [now()->format('Y-m-d H:i:s'), $hold])->get();
    }

    /** একসাথে সর্বোচ্চ কয়টা বাইরে */
    private static function peak(Collection $busy, string $from, string $to): int
    {
        return (int) $busy->pluck('from')->push($from)->filter(fn ($p) => $p >= $from && $p < $to)->unique()->map(fn ($p) => $busy->filter(fn ($b) => $b->from <= $p && $b->to > $p)->sum('qty'))->max();
    }

    public function free(RentalItem $i, CarbonInterface $from, CarbonInterface $to, ?int $except = null): int
    {
        return max(0, $i->qty - self::peak($this->busy($from, $to, [$i->id], $except), $from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')));
    }

    /** @return Collection<int, array{item: RentalItem, days: array<string, array{free:int, who:string}>}> */
    public function calendar(CarbonImmutable $from, int $days): Collection
    {
        $busy = $this->busy($from, $from->addDays($days))->groupBy('rental_item_id');

        return RentalItem::where('is_active', true)->orderBy('name')->get()->map(function (RentalItem $i) use ($busy, $from, $days) {
            $out = [];
            for ($d = 0; $d < $days; $d++) {
                [$a, $b] = [$from->addDays($d)->format('Y-m-d H:i:s'), $from->addDays($d + 1)->format('Y-m-d H:i:s')];
                $in = ($busy[$i->id] ?? collect())->filter(fn ($x) => $x->from < $b && $x->to > $a);
                $out[$from->addDays($d)->toDateString()] = ['free' => max(0, $i->qty - self::peak($in, $a, $b)), 'who' => $in->map(fn ($x) => $x->rental_no.' '.$x->customer.' × '.$x->qty)->implode(', ')];
            }

            return ['item' => $i, 'days' => $out];
        });
    }

    /**
     * ভাড়ার হিসাব (দাম সবসময় জিনিসের তালিকা থেকে)।
     *
     * @param  array<int, array{rental_item_id:mixed, qty:mixed}>  $lines
     * @return array{units:int, lines:array, sum:float, deposit:float}
     */
    public function quote(array $lines, CarbonInterface $from, CarbonInterface $to, string $unit): array
    {
        $want = collect($lines)->filter(fn ($l) => ! empty($l['rental_item_id']) && (int) ($l['qty'] ?? 0) > 0)->groupBy('rental_item_id')->map(fn ($g) => (int) $g->sum('qty'));
        $items = RentalItem::whereKey($want->keys())->get();
        $units = self::units($from, $to, $unit);
        $out = $items->map(fn (RentalItem $i) => ['rental_item_id' => $i->id, 'name' => $i->label(), 'qty' => $want[$i->id], 'price' => $i->price($unit)])->all();

        return ['units' => $units, 'lines' => $out, 'sum' => round(collect($out)->sum(fn ($l) => $l['qty'] * $l['price'] * $units), 2), 'deposit' => round($items->sum(fn ($i) => $i->deposit * $want[$i->id]), 2)];
    }

    /** @param  array<string, mixed>  $d */
    public function save(?Rental $r, array $d, User $by): Rental
    {
        [$from, $to] = [CarbonImmutable::parse($d['starts_at']), CarbonImmutable::parse($d['ends_at'])];
        $unit = isset(Rental::UNITS[$d['unit'] ?? '']) ? $d['unit'] : 'day';
        if ($to->lte($from)) {
            throw new RuntimeException('The return time must be after the start.');
        }
        if ($to->lte(now())) {
            throw new RuntimeException('The return time has already passed.');
        }

        return DB::transaction(function () use ($r, $d, $by, $from, $to, $unit) {
            if ($r) {
                $r = Rental::lockForUpdate()->findOrFail($r->id);
                $r->status === 'booked' || throw new RuntimeException('Only a booking that is not given out yet can be changed.');
            }
            // জিনিসের row lock: দুজন একসাথে বুক করলেও একজন পায়
            RentalItem::whereKey(collect($d['lines'] ?? [])->pluck('rental_item_id')->filter()->unique()->sort()->values()->all())->orderBy('id')->lockForUpdate()->get();
            $q = $this->quote($d['lines'] ?? [], $from, $to, $unit);
            $q['lines'] ?: throw new RuntimeException('Add at least one item.');
            foreach ($q['lines'] as $l) {
                $i = RentalItem::find($l['rental_item_id']);
                $free = $this->free($i, $from, $to, $r?->id);
                $l['qty'] <= $free || throw new RuntimeException($i->label().': '.($free ? 'only '.$free.' free' : 'not free').' at that time.');
                $l['price'] > 0 || throw new RuntimeException($i->label().' has no price by '.$unit.'.');
            }
            $discount = round(max(0, (float) ($d['discount'] ?? 0)), 2);
            $discount <= $q['sum'] || throw new RuntimeException('Discount is more than the rent.');
            $deposit = filled($d['deposit'] ?? null) ? round((float) $d['deposit'], 2) : $q['deposit'];
            $deposit >= 0 || throw new RuntimeException('Check the deposit.');
            $data = ['starts_at' => $from, 'ends_at' => $to, 'unit' => $unit, 'units' => $q['units'], 'discount' => $discount, 'amount' => round($q['sum'] - $discount, 2), 'deposit' => $deposit, 'note' => $d['note'] ?? null];
            if ($r) {
                $r->update($data);
                $r->lines()->delete();
            } else {
                $last = Rental::lockForUpdate()->orderByDesc('id')->value('rental_no');
                $r = Rental::create($data + ['rental_no' => 'RN-'.str_pad((string) ($last ? (int) substr($last, 3) + 1 : 1), 5, '0', STR_PAD_LEFT), 'customer_id' => CustomerPick::save($d)->id, 'created_by' => $by->id]);
            }
            $r->lines()->createMany($q['lines']);

            return $r->load('lines');
        });
    }

    /** ভ্যাটসহ ভাড়ার বিল কত হবে */
    public static function total(Rental $r): float
    {
        [$vat, $incl] = app(Vat::class)->on($r->amount);

        return round($r->amount + ($incl ? 0 : $vat), 2);
    }

    /** জামানত নেয়া (একবার): দেনা হিসেবে থাকে, আয় নয় */
    public function takeDeposit(Rental $r, float $amount, string $method): void
    {
        $amount = round($amount, 2);
        DB::transaction(function () use ($r, $amount, $method) {
            $r = Rental::lockForUpdate()->findOrFail($r->id);
            in_array($r->status, ['booked', 'out'], true) && $r->deposit_paid <= 0 || throw new RuntimeException('The deposit is already taken.');
            $amount > 0 && isset(CustomerPayments::methods()[$method]) || throw new RuntimeException('Enter the deposit and how it was paid.');
            $r->update(['deposit_paid' => $amount, 'deposit_method' => $method]);
            $this->poster->rentalDeposit($r);
        });
    }

    /** জিনিস দেয়া: ভাড়ার বিল হয় (পুরো, আংশিক বা বাকি) @param array{paid?:mixed, method?:?string, reference?:?string} $d */
    public function handOut(Rental $r, array $d, User $by): Rental
    {
        return DB::transaction(function () use ($r, $d, $by) {
            $r = Rental::lockForUpdate()->with('lines', 'customer')->findOrFail($r->id);
            $r->status === 'booked' || throw new RuntimeException('This rental was already given out or cancelled.');
            // হাতে আছে তো? আগেরজন এখনো না ফেরালে, বা আগেভাগে দিলে অন্যের বুকিংয়ে পড়লে দেয়া যায় না
            RentalItem::whereKey($r->lines->pluck('rental_item_id'))->orderBy('id')->lockForUpdate()->get();
            foreach ($r->lines as $l) {
                $i = RentalItem::find($l->rental_item_id);
                $free = $i ? $this->free($i, now(), max($r->ends_at, now()->addMinute()), $r->id) : $l->qty;
                $l->qty <= $free || throw new RuntimeException($l->name.': '.($free ? 'only '.$free.' is here' : 'not here').' now. Another customer still has it or booked it.');
            }
            $order = null;
            if ($r->amount > 0) {
                $when = $r->starts_at->format('j M').' – '.$r->ends_at->format('j M Y');
                $order = $this->bills->make('rental', $r->customer, $r->lines->map(fn ($l) => ['name' => $l->name.', '.$r->length().' ('.$when.')', 'qty' => $l->qty, 'amount' => round($l->price * $r->units, 2)])->all(),
                    ['discount' => $r->discount, 'paid' => $d['paid'] ?? 0, 'method' => $d['method'] ?? 'cash', 'reference' => $d['reference'] ?? null, 'note' => 'Rental '.$r->rental_no], $by);
            }
            $r->update(['status' => 'out', 'out_at' => now(), 'order_id' => $order?->id]);

            return $r;
        });
    }

    /** দেরির টাকার পরামর্শ: বাড়তি দিন বা ঘণ্টা × দাম */
    public static function lateCharge(Rental $r, ?CarbonInterface $at = null): float
    {
        $at ??= now();

        return $at->gt($r->ends_at) ? round(self::units($r->ends_at, $at, $r->unit) * $r->lines->sum(fn ($l) => $l->qty * $l->price), 2) : 0.0;
    }

    /**
     * ফেরত: দেরি আর ক্ষতির আলাদা বিল; জামানত থেকে আগে বাকি কাটে, বাকিটা কাস্টমারকে ফেরত।
     *
     * @param  array{late?:mixed, damage?:mixed, damage_note?:?string, back_method?:?string}  $d
     */
    public function giveBack(Rental $r, array $d, User $by): Rental
    {
        [$late, $damage] = [round((float) ($d['late'] ?? 0), 2), round((float) ($d['damage'] ?? 0), 2)];
        $back = (string) ($d['back_method'] ?? 'cash');

        return DB::transaction(function () use ($r, $d, $by, $late, $damage, $back) {
            $r = Rental::lockForUpdate()->with('lines', 'customer', 'order')->findOrFail($r->id);
            $r->status === 'out' || throw new RuntimeException('This rental is not with the customer.');
            $late >= 0 && $damage >= 0 || throw new RuntimeException('Check the amounts.');
            $lines = array_filter([$late > 0 ? ['name' => 'Late return, '.$r->rental_no, 'amount' => $late] : null, $damage > 0 ? ['name' => 'Damage'.(filled($d['damage_note'] ?? null) ? ': '.$d['damage_note'] : '').', '.$r->rental_no, 'amount' => $damage] : null]);
            $extra = $lines ? $this->bills->make('rental', $r->customer, array_values($lines), ['note' => 'Rental '.$r->rental_no, 'warehouse_id' => $r->order?->warehouse_id], $by) : null;
            $r->update(['status' => 'returned', 'returned_at' => now(), 'extra_order_id' => $extra?->id]);
            $this->settleDeposit($r->load('extraOrder'), $back, $by);

            return $r;
        });
    }

    /** জামানত থেকে বাকি বিল, তারপর হাতে ফেরত */
    private function settleDeposit(Rental $r, string $back, User $by): void
    {
        if ($r->deposit_paid <= 0) {
            return;
        }
        isset(CustomerPayments::methods()[$back]) || throw new RuntimeException('Choose how the deposit is given back.');
        $left = $r->deposit_paid;
        foreach (array_filter([$r->order, $r->extraOrder]) as $o) {
            $take = round(min($left, $o->status === \App\Models\Order::DELIVERED ? $o->posDue() : 0), 2);
            if ($take > 0) {
                $this->payments->receiveOnInvoice($o, $take, $r->deposit_method, null, 'From the deposit of '.$r->rental_no, $by);
                $left = round($left - $take, 2);
            }
        }
        $r->update(['deposit_back' => $left]);
        $this->poster->rentalDepositBack($r, $back);
    }

    public function cancel(Rental $r, ?string $back, User $by): void
    {
        DB::transaction(function () use ($r, $back, $by) {
            $r = Rental::lockForUpdate()->findOrFail($r->id);
            $r->status === 'booked' || throw new RuntimeException('Only a booking that is not given out yet can be cancelled.');
            $r->update(['status' => 'cancelled']);
            $this->settleDeposit($r, $back ?: 'cash', $by);
        });
    }

    /** rentals:remind (প্রতি ঘণ্টায়): সময় পেরিয়েও না ফিরলে একবার */
    public function remind(): int
    {
        if (! self::on()) {
            return 0;
        }
        $n = 0;
        foreach (Rental::with('customer', 'lines')->where('status', 'out')->where('reminded', false)->where('ends_at', '<', now()->subHour())->get() as $r) {
            $r->update(['reminded' => true]);
            StaffBell::ring('rentals', 'Not returned: '.$r->rental_no, $r->customer->name.' '.$r->customer->phone.' · '.$r->lines->map(fn ($l) => $l->name.' × '.$l->qty)->implode(', '), RentalResource::getUrl('view', ['record' => $r->id], panel: 'admin'), 'heroicon-o-clock', 'danger');
            $n++;
        }

        return $n;
    }
}
