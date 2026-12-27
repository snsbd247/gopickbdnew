<?php

namespace App\Services\Hrm;

use App\Models\CommissionRule;
use App\Models\Employee;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Services\Garage\Garage;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Sync\Node;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * বিক্রির কমিশন / ইনসেনটিভ (v1.47.0, plan.md §১৪.ট-১১)।
 *
 * বিক্রি = যে মাসে ডেলিভারি/হাতে দেয়া হয়েছে সেই মাসে, মালের দাম − ছাড় (ডেলিভারি চার্জ আর VAT ছাড়া), যে লগইন থেকে বিক্রি (created_by)।
 * ফেরত = যে মাসে ফেরত হয়েছে সেই মাসে বাদ। তাই আগের মাসের বেতন দেয়া হয়ে গেলেও পরে ফেরত এলে পরের মাসে কাটা যায়।
 */
class Commissions
{
    public const SETTING = 'general.commission_on';

    /** বিক্রির কমিশন (নিয়মগুলো) চালু কিনা */
    public static function salesOn(): bool
    {
        return Modules::enabled('hrm') && ! Node::isLocal() && (bool) app(SettingsRepository::class)->get(self::SETTING);
    }

    /** বিক্রির কমিশন, অথবা গ্যারেজের মিস্ত্রির কমিশন (v1.50.0) */
    public static function on(): bool
    {
        return self::salesOn() || (Modules::enabled('hrm') && ! Node::isLocal() && Garage::commissionOn());
    }

    /**
     * @param  int[]  $userIds
     * @return array<int, array<string, array{sales: float, returns: float, orders: int}>> user id => source => ...
     */
    public function sales(array $userIds, string $month): array
    {
        $out = [];
        if (! $userIds) {
            return $out;
        }
        $from = Carbon::parse($month.'-01')->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $sources = array_keys(CommissionRule::SOURCES);
        $add = function (int $u, string $src, string $k, float|int $v) use (&$out) {
            $out[$u][$src] ??= ['sales' => 0.0, 'returns' => 0.0, 'orders' => 0];
            $out[$u][$src][$k] += $v;
        };
        $mine = fn () => DB::table('orders')->whereIn('orders.created_by', $userIds)->whereIn('orders.source', $sources)->whereNotNull('orders.delivered_at');

        $mine()->whereBetween('orders.delivered_at', [$from, $to])->where('orders.status', '!=', Order::CANCELLED)
            ->groupBy('orders.created_by', 'orders.source')
            ->selectRaw('orders.created_by u, orders.source src, SUM(orders.subtotal - orders.discount) s, COUNT(*) n')->get()
            ->each(function ($r) use ($add) {
                $add((int) $r->u, $r->src, 'sales', (float) $r->s);
                $add((int) $r->u, $r->src, 'orders', (int) $r->n);
            });

        // পুরো অর্ডার Returned — যেদিন Returned হয়েছে সেই মাসে
        $mine()->where('orders.status', Order::RETURNED)
            ->whereIn('orders.id', DB::table('order_status_histories')->select('order_id')->where('to_status', Order::RETURNED)->whereBetween('created_at', [$from, $to]))
            ->groupBy('orders.created_by', 'orders.source')
            ->selectRaw('orders.created_by u, orders.source src, SUM(orders.subtotal - orders.discount) s')->get()
            ->each(fn ($r) => $add((int) $r->u, $r->src, 'returns', (float) $r->s));

        // আংশিক ফেরত (অর্ডার Delivered-ই থাকে) — রিটার্ন শেষ হওয়ার মাসে; ছাড়ের অনুপাতে
        ReturnRequest::with('items')->where('status', 'completed')->whereBetween('completed_at', [$from, $to])
            ->whereIn('order_id', $mine()->where('orders.status', '!=', Order::RETURNED)->select('orders.id'))
            ->get()->groupBy('order_id')->each(function ($reqs, $orderId) use ($add) {
                $o = DB::table('orders')->where('id', $orderId)->first(['created_by', 'source', 'subtotal', 'discount']);
                $sub = (float) $o->subtotal;
                $value = min($sub, $reqs->sum(fn (ReturnRequest $r) => $r->itemsValue()));
                if ($sub > 0 && $value > 0) {
                    $add((int) $o->created_by, $o->source, 'returns', round($value * max(0, $sub - (float) $o->discount) / $sub, 2));
                }
            });

        return $out;
    }

    /**
     * এক মাসের হিসাব (লগইন যুক্ত কর্মী)।
     *
     * @param  iterable<Employee>|null  $employees
     * @return array<int, array{employee: Employee, sales: float, returns: float, net: float, orders: int, amount: float, lines: array<int, array{0: string, 1: float}>}>
     */
    public function month(string $month, ?iterable $employees = null): array
    {
        $employees = collect($employees ?? Employee::where('status', 'active')->whereNotNull('user_id')->orderBy('name')->get())->filter(fn ($e) => $e->user_id);
        $rules = self::salesOn() ? CommissionRule::where('is_active', true)->orderBy('id')->get() : collect();
        $garage = Garage::commissions($employees->pluck('user_id')->map(fn ($v) => (int) $v)->all(), $month);
        $sales = $this->sales($employees->pluck('user_id')->map(fn ($v) => (int) $v)->all(), $month);
        $out = [];
        foreach ($employees as $e) {
            $by = $sales[(int) $e->user_id] ?? [];
            $net = fn (array $keys) => round(collect($by)->only($keys)->sum(fn ($r) => $r['sales'] - $r['returns']), 2);
            $lines = [];
            foreach ($rules as $r) {
                if ($r->covers($e->id) && ($amount = $r->amountFor($net($r->sourceKeys()))) > 0) {
                    $lines[] = [$r->name, $amount];
                }
            }
            $g = $garage[(int) $e->user_id] ?? null; // মিস্ত্রি: শেষ করা কাজের মজুরির %
            if ($g && $g['amount'] > 0) {
                $lines[] = ['Garage work ('.$g['works'].', labour '.number_format($g['labour']).')', $g['amount']];
            }
            $out[$e->id] = [
                'employee' => $e,
                'sales' => round(collect($by)->sum('sales'), 2), 'returns' => round(collect($by)->sum('returns'), 2),
                'net' => $net(array_keys(CommissionRule::SOURCES)), 'orders' => (int) collect($by)->sum('orders'),
                'amount' => round(array_sum(array_column($lines, 1)), 2), 'lines' => $lines,
            ];
        }

        return $out;
    }

    /** payslip-এর ছোট লেখা: "POS commission ৳1,200 · Target ৳2,000" */
    public static function note(array $row): ?string
    {
        if (! $row['lines']) {
            return null;
        }
        $s = ($row['net'] != 0 ? 'Sales '.number_format($row['net']).': ' : '').collect($row['lines'])->map(fn ($l) => $l[0].' '.number_format($l[1], 2))->implode(' + ');

        return mb_substr($s, 0, 200);
    }
}
