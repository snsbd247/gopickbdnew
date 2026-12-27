<?php

namespace App\Services\Fleet;

use App\Filament\Resources\FleetVehicleResource;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FleetLog;
use App\Models\FleetVehicle;
use App\Models\User;
use App\Support\Modules;
use App\Support\StaffBell;
use App\Sync\Node;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** নিজেদের গাড়ির তেল, মেরামত, কিলোমিটার আর কাগজ (মডিউল fleet, plan.md §১৪.ঠ ১৮)। খরচ Expenses-এ বসে, তাই লাভের হিসাবেও থাকে */
class Fleet
{
    public const MODULE = 'fleet';

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! Node::isLocal();
    }

    /** @param  array<string, mixed>  $d */
    public function add(FleetVehicle $v, array $d, User $by): FleetLog
    {
        [$name, $category] = FleetLog::KINDS[$d['kind'] ?? ''] ?? throw new RuntimeException('Choose what it is.');
        $on = CarbonImmutable::parse($d['logged_on'])->startOfDay();
        $km = filled($d['km'] ?? null) ? (int) $d['km'] : null;
        $amount = round((float) ($d['amount'] ?? 0), 2);
        $litres = $d['kind'] === 'fuel' && filled($d['litres'] ?? null) ? round((float) $d['litres'], 2) : null;
        if ($on->isFuture()) {
            throw new RuntimeException('The date cannot be in the future.');
        }
        if ($category ? $amount <= 0 : $km === null) {
            throw new RuntimeException($category ? 'Enter the amount.' : 'Enter the kilometres on the meter.');
        }
        if ($km !== null) {
            // মিটার পেছনে যায় না: আগের আর পরের লেখার মাঝে থাকতে হবে
            $low = max($v->start_km, (int) $v->logs()->reorder()->whereDate('logged_on', '<=', $on)->max('km'));
            $high = $v->logs()->reorder()->whereDate('logged_on', '>', $on)->min('km');
            if ($km < $low || ($high !== null && $km > (int) $high)) {
                throw new RuntimeException('The meter must be '.($km < $low ? number_format($low).' km or more' : number_format((int) $high).' km or less').' on this date.');
            }
        }

        return DB::transaction(function () use ($v, $d, $by, $name, $category, $on, $km, $amount, $litres) {
            $e = $category ? Expense::create(['expense_category_id' => ExpenseCategory::firstOrCreate(['name' => $category])->id, 'expense_date' => $on, 'amount' => $amount, 'method' => $d['method'] ?? 'cash', 'account_id' => ($d['account_id'] ?? null) ?: null,
                'note' => mb_substr($v->plate.' · '.$name.($litres ? ' '.$litres.' L' : '').(filled($d['note'] ?? null) ? ' · '.$d['note'] : ''), 0, 500), 'created_by' => $by->id]) : null;

            return $v->logs()->create(['kind' => $d['kind'], 'logged_on' => $on, 'km' => $km, 'litres' => $litres, 'expense_id' => $e?->id, 'note' => $d['note'] ?? null, 'created_by' => $by->id]);
        });
    }

    /** লেখা মুছলে খরচও যায় (হিসাবে উল্টো এন্ট্রি বসে) */
    public function remove(FleetLog $l): void
    {
        DB::transaction(function () use ($l) {
            $e = $l->expense;
            $l->delete();
            $e?->delete();
        });
    }

    /** @return array{cost: float, fuel: float, litres: float, km: int, per_km: ?float, per_litre: ?float, meter: int} */
    public function stats(FleetVehicle $v, string $from, string $to): array
    {
        $rows = DB::table('fleet_logs as l')->leftJoin('expenses as e', 'e.id', '=', 'l.expense_id')->where('l.fleet_vehicle_id', $v->id)->where('l.logged_on', '>=', $from)->where('l.logged_on', '<=', $to)
            ->selectRaw("coalesce(sum(e.amount), 0) cost, coalesce(sum(case when l.kind = 'fuel' then e.amount end), 0) fuel, coalesce(sum(l.litres), 0) litres, max(l.km) km")->first();
        $before = max($v->start_km, (int) $v->logs()->reorder()->whereDate('logged_on', '<', $from)->max('km'));
        $km = max(0, (int) $rows->km - $before);
        [$cost, $litres] = [round((float) $rows->cost, 2), round((float) $rows->litres, 2)];

        return ['cost' => $cost, 'fuel' => round((float) $rows->fuel, 2), 'litres' => $litres, 'km' => $km, 'per_km' => $km ? round($cost / $km, 2) : null, 'per_litre' => $km && $litres > 0 ? round($km / $litres, 1) : null,
            'meter' => max($v->start_km, (int) $v->logs()->reorder()->max('km'))];
    }

    /** fleet:remind (রোজ সকালে): কাগজ শেষের ৩০ দিন আগে, প্রতি তারিখে একবার */
    public function remind(): int
    {
        if (! self::on()) {
            return 0;
        }
        $n = 0;
        foreach (FleetVehicle::where('is_active', true)->get() as $v) {
            $told = $v->papers_warned ?? [];
            $new = collect(FleetVehicle::PAPERS)->filter(fn ($l, $k) => $v->{$k}?->lte(today()->addDays(FleetVehicle::WARN_DAYS)) && ($told[$k] ?? null) !== $v->{$k}->toDateString());
            if ($new->isEmpty()) {
                continue;
            }
            $v->update(['papers_warned' => $new->mapWithKeys(fn ($l, $k) => [$k => $v->{$k}->toDateString()])->all() + $told]);
            StaffBell::ring('fleet', $v->plate.': '.$new->implode(', ').' ending', $new->map(fn ($l, $k) => $l.' '.$v->{$k}->format('j M Y'))->implode(' · '), FleetVehicleResource::getUrl('view', ['record' => $v->id], panel: 'admin'), 'heroicon-o-truck');
            $n++;
        }

        return $n;
    }
}
