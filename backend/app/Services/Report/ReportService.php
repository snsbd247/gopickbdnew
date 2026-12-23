<?php

namespace App\Services\Report;

use App\Models\Order;
use App\Models\Shipment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * অ্যাডমিন রিপোর্ট: সেলস, সোর্স, ল্যান্ডিং পেজ, প্রোডাক্ট, কুরিয়ার, স্টাফ।
 * "বিক্রি" = বাতিল/রিটার্ন বাদে অর্ডারের মোট; তারিখ = অর্ডার তৈরির তারিখ (কুরিয়ার রিপোর্টে পাঠানোর তারিখ)।
 */
class ReportService
{
    public const LOST = [Order::CANCELLED, Order::RETURNED];
    public const DELIVERED = [Order::DELIVERED, Order::PARTIAL_DELIVERED];

    private CarbonImmutable $from;
    private CarbonImmutable $to;

    public function __construct(?string $from = null, ?string $to = null)
    {
        $this->from = CarbonImmutable::parse($from ?? now()->startOfMonth())->startOfDay();
        $this->to = CarbonImmutable::parse($to ?? now())->endOfDay();
        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to->startOfDay(), $this->from->endOfDay()];
        }
    }

    public function range(): array
    {
        return [$this->from, $this->to];
    }

    private function orders()
    {
        return Order::query()->whereBetween('orders.created_at', [$this->from, $this->to]);
    }

    private static function rate(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    public function summary(): array
    {
        $r = $this->orders()->selectRaw(
            'count(*) as orders,
             sum(case when status not in (?, ?) then total else 0 end) as sales,
             sum(case when status not in (?, ?) then 1 else 0 end) as valid,
             sum(case when status in (?, ?) then 1 else 0 end) as delivered,
             sum(case when status = ? then 1 else 0 end) as returned,
             sum(case when status = ? then 1 else 0 end) as cancelled,
             sum(case when status in (?, ?) then total else 0 end) as delivered_sales',
            [...self::LOST, ...self::LOST, ...self::DELIVERED, Order::RETURNED, Order::CANCELLED, ...self::DELIVERED]
        )->first();

        $valid = (int) $r->valid;

        return [
            'orders' => (int) $r->orders,
            'sales' => (float) $r->sales,
            'avg_order' => $valid ? round((float) $r->sales / $valid) : 0,
            'delivered' => (int) $r->delivered,
            'delivered_sales' => (float) $r->delivered_sales,
            'returned' => (int) $r->returned,
            'cancelled' => (int) $r->cancelled,
            'return_rate' => self::rate((int) $r->returned, (int) $r->delivered + (int) $r->returned),
        ];
    }

    /** সোর্স অনুযায়ী (ওয়েবসাইট, ল্যান্ডিং, WhatsApp, Facebook, ফোন) */
    public function bySource(): Collection
    {
        return $this->orders()->selectRaw(
            'source, count(*) as orders,
             sum(case when status not in (?, ?) then total else 0 end) as sales,
             sum(case when status in (?, ?) then 1 else 0 end) as delivered,
             sum(case when status = ? then 1 else 0 end) as returned,
             sum(case when status = ? then 1 else 0 end) as cancelled',
            [...self::LOST, ...self::DELIVERED, Order::RETURNED, Order::CANCELLED]
        )->groupBy('source')->orderByDesc('orders')->get()
            ->map(fn ($r) => [
                'source' => Order::SOURCES[$r->source] ?? $r->source,
                'orders' => (int) $r->orders,
                'sales' => (float) $r->sales,
                'delivered' => (int) $r->delivered,
                'returned' => (int) $r->returned,
                'cancelled' => (int) $r->cancelled,
                'return_rate' => self::rate((int) $r->returned, (int) $r->delivered + (int) $r->returned),
            ])->values();
    }

    /** ল্যান্ডিং পেজ: ভিজিট → অর্ডার (কনভার্শন রেট) */
    public function byLanding(): Collection
    {
        $visits = DB::table('landing_page_visits')
            ->whereBetween('date', [$this->from->toDateString(), $this->to->toDateString()])
            ->groupBy('landing_page_id')->selectRaw('landing_page_id, sum(visits) as v')->pluck('v', 'landing_page_id');

        $orders = $this->orders()->whereNotNull('landing_page_id')
            ->selectRaw(
                'landing_page_id, count(*) as orders,
                 sum(case when status not in (?, ?) then total else 0 end) as sales,
                 sum(case when status in (?, ?) then 1 else 0 end) as delivered',
                [...self::LOST, ...self::DELIVERED]
            )->groupBy('landing_page_id')->get()->keyBy('landing_page_id');

        $ids = $visits->keys()->merge($orders->keys())->unique();

        return DB::table('landing_pages')->whereIn('id', $ids)->get(['id', 'title', 'slug'])
            ->map(function ($lp) use ($visits, $orders) {
                $o = $orders->get($lp->id);
                $v = (int) ($visits[$lp->id] ?? 0);
                $n = (int) ($o->orders ?? 0);

                return [
                    'landing' => $lp->title.' (/lp/'.$lp->slug.')',
                    'visits' => $v,
                    'orders' => $n,
                    'conversion' => self::rate($n, $v),
                    'sales' => (float) ($o->sales ?? 0),
                    'delivered' => (int) ($o->delivered ?? 0),
                ];
            })->sortByDesc('orders')->values();
    }

    /** টপ প্রোডাক্ট (বিক্রিত পরিমাণ) */
    public function byProduct(int $limit = 20): Collection
    {
        return \App\Support\Branches::apply(DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id'), 'orders.branch_id')
            ->whereBetween('orders.created_at', [$this->from, $this->to])
            ->whereNotIn('orders.status', self::LOST)
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->selectRaw('order_items.product_id, order_items.product_name, sum(order_items.qty) as qty, sum(order_items.line_total) as sales, count(distinct orders.id) as orders')
            ->orderByDesc('qty')->limit($limit)->get()
            ->map(fn ($r) => ['product' => $r->product_name, 'qty' => \App\Support\Qty::of($r->qty), 'orders' => (int) $r->orders, 'sales' => (float) $r->sales]);
    }

    /** কুরিয়ার: পাঠানো, ডেলিভারড, রিটার্ন, COD (পাঠানোর তারিখ অনুযায়ী) */
    public function byCourier(): Collection
    {
        return DB::table('shipments')->join('orders', 'orders.id', '=', 'shipments.order_id')
            ->whereBetween('shipments.sent_at', [$this->from, $this->to])
            ->groupBy('shipments.courier')
            ->selectRaw(
                'shipments.courier, count(*) as sent,
                 sum(case when orders.status in (?, ?) then 1 else 0 end) as delivered,
                 sum(case when orders.status = ? then 1 else 0 end) as returned,
                 sum(case when orders.status in (?, ?) then shipments.cod_amount else 0 end) as cod_due,
                 sum(case when shipments.cod_settled = 1 then shipments.cod_amount else 0 end) as cod_received,
                 sum(coalesce(shipments.delivery_fee, 0)) as fees',
                [...self::DELIVERED, Order::RETURNED, ...self::DELIVERED]
            )->get()
            ->map(fn ($r) => [
                'courier' => Shipment::label($r->courier),
                'sent' => (int) $r->sent,
                'delivered' => (int) $r->delivered,
                'returned' => (int) $r->returned,
                'in_transit' => (int) $r->sent - (int) $r->delivered - (int) $r->returned,
                'return_rate' => self::rate((int) $r->returned, (int) $r->delivered + (int) $r->returned),
                'cod_due' => (float) $r->cod_due,
                'cod_received' => (float) $r->cod_received,
                'fees' => (float) $r->fees,
            ]);
    }

    /** স্টাফ: ম্যানুয়াল অর্ডার, কল, কনফার্ম, বাতিল */
    public function byStaff(): Collection
    {
        $created = $this->orders()->whereNotNull('created_by')->groupBy('created_by')
            ->selectRaw('created_by as u, count(*) as c, sum(case when status not in (?, ?) then total else 0 end) as s', self::LOST)
            ->get()->keyBy('u');
        $calls = DB::table('order_calls')->whereBetween('created_at', [$this->from, $this->to])->whereNotNull('staff_id')
            ->groupBy('staff_id')->selectRaw('staff_id as u, count(*) as c')->pluck('c', 'u');
        $history = fn (string $status) => DB::table('order_status_histories')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->where('to_status', $status)->whereNotNull('changed_by')
            ->groupBy('changed_by')->selectRaw('changed_by as u, count(*) as c')->pluck('c', 'u');
        $confirmed = $history(Order::CONFIRMED);
        $cancelled = $history(Order::CANCELLED);

        $ids = $created->keys()->merge($calls->keys())->merge($confirmed->keys())->merge($cancelled->keys())->unique();

        return DB::table('users')->whereIn('id', $ids)->get(['id', 'name'])
            ->map(fn ($u) => [
                'staff' => $u->name,
                'manual_orders' => (int) ($created->get($u->id)->c ?? 0),
                'manual_sales' => (float) ($created->get($u->id)->s ?? 0),
                'calls' => (int) ($calls[$u->id] ?? 0),
                'confirmed' => (int) ($confirmed[$u->id] ?? 0),
                'cancelled' => (int) ($cancelled[$u->id] ?? 0),
            ])->sortByDesc('confirmed')->values();
    }

    /**
     * লাভ-খরচ: ডেলিভারড বিক্রি − পণ্যের কেনা দাম (বিক্রির সময়ের unit_cost; পুরনো লাইনে প্রোডাক্টের বর্তমান cost) − কুরিয়ার চার্জ − খরচ।
     * পারচেজ আলাদা দেখানো হয় (স্টকে টাকা আটকানো, খরচ নয়)।
     */
    public function profit(): array
    {
        $delivered = \App\Support\Branches::apply(DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id'), 'orders.branch_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->whereBetween('orders.created_at', [$this->from, $this->to])
            ->whereIn('orders.status', self::DELIVERED)
            ->selectRaw('coalesce(sum(order_items.line_total), 0) as revenue, coalesce(sum(order_items.qty * coalesce(order_items.unit_cost, products.cost_price, 0)), 0) as cogs')
            ->first();
        $deliveryIncome = (float) Order::query()->whereBetween('created_at', [$this->from, $this->to])->whereIn('status', self::DELIVERED)
            ->selectRaw('coalesce(sum(delivery_charge - discount), 0) as d')->value('d');
        $courierFees = (float) DB::table('shipments')->join('orders', 'orders.id', '=', 'shipments.order_id')
            ->whereBetween('orders.created_at', [$this->from, $this->to])
            ->whereIn('orders.status', [...self::DELIVERED, Order::RETURNED])->sum('shipments.delivery_fee');
        $expenses = (float) \App\Support\Branches::apply(DB::table('expenses'), 'expenses.branch_id')->whereBetween('expense_date', [$this->from->toDateString(), $this->to->toDateString()])->sum('amount');
        $purchases = (float) DB::table('purchases')->where('status', 'received')
            ->whereBetween('purchase_date', [$this->from->toDateString(), $this->to->toDateString()])->sum('total');

        $revenue = (float) $delivered->revenue + $deliveryIncome;
        $gross = $revenue - (float) $delivered->cogs - $courierFees;

        return [
            'revenue' => $revenue,
            'cogs' => (float) $delivered->cogs,
            'courier_fees' => $courierFees,
            'gross_profit' => $gross,
            'expenses' => $expenses,
            'net_profit' => $gross - $expenses,
            'purchases' => $purchases,
        ];
    }

    /** খরচ — ক্যাটাগরি অনুযায়ী */
    public function expensesByCategory(): Collection
    {
        return \App\Support\Branches::apply(DB::table('expenses'), 'expenses.branch_id')->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->whereBetween('expense_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->groupBy('expense_categories.name')
            ->selectRaw('expense_categories.name as category, count(*) as entries, sum(expenses.amount) as amount')
            ->orderByDesc('amount')->get()
            ->map(fn ($r) => ['category' => $r->category, 'entries' => (int) $r->entries, 'amount' => (float) $r->amount]);
    }

    /** দিনভিত্তিক (চার্টের জন্য) */
    public function daily(): Collection
    {
        $rows = $this->orders()
            ->selectRaw('date(created_at) as d, count(*) as orders, sum(case when status not in (?, ?) then total else 0 end) as sales', self::LOST)
            ->groupBy('d')->get()->keyBy(fn ($r) => (string) $r->d);

        $out = collect();
        for ($d = $this->from; $d <= $this->to; $d = $d->addDay()) {
            $r = $rows->get($d->toDateString());
            $out->push(['date' => $d->toDateString(), 'orders' => (int) ($r->orders ?? 0), 'sales' => (float) ($r->sales ?? 0)]);
        }

        return $out;
    }

    /** সব রিপোর্ট এক CSV-তে (সেকশন অনুযায়ী) */
    public function toCsv($out): void
    {
        fputcsv($out, [\App\Support\Brand::name().' report', $this->from->toDateString().' to '.$this->to->toDateString()]);
        $sections = [
            'Summary' => collect([$this->summary()]),
            'Profit & expenses' => collect([$this->profit()]),
            'Expenses by category' => $this->expensesByCategory(),
            'By source' => $this->bySource(),
            'Landing pages' => $this->byLanding(),
            'Top products' => $this->byProduct(),
            'Couriers' => $this->byCourier(),
            'Staff' => $this->byStaff(),
            'Daily' => $this->daily(),
        ];
        foreach ($sections as $title => $rows) {
            fputcsv($out, []);
            fputcsv($out, [$title]);
            if ($rows->isEmpty()) {
                fputcsv($out, ['(no data)']);

                continue;
            }
            fputcsv($out, array_map(fn ($k) => str_replace('_', ' ', $k), array_keys($rows->first())));
            foreach ($rows as $r) {
                // Excel-এ ফর্মুলা চালানো ঠেকাতে (= + - @ দিয়ে শুরু লেখা — যেমন ভেন্ডরের দেয়া প্রোডাক্টের নাম)
                fputcsv($out, array_map(fn ($v) => is_string($v) ? OrderCsvExporter::safe($v) : ($v ?? ''), array_values($r)));
            }
        }
    }
}
