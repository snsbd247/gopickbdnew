<?php

namespace App\Services\Report;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * MIS রিপোর্ট (v1.13.1, মালিকের অনুমোদিত তালিকা)। প্রতিটা রিপোর্ট একই আকারে ফেরত দেয়:
 * ['cols' => [key => label], 'types' => [key => money|qty|int|pct|text], 'rows' => [[...]], 'total' => ?[...]]
 *
 * "বিক্রি" = বাতিল/রিটার্ন বাদে অর্ডার, তারিখ = অর্ডার তৈরির দিন।
 * $userId দিলে (ক্যাশিয়ার) শুধু তার নিজের বানানো বিল/অর্ডার গোনা হয়।
 */
class MisReport
{
    /** বিভাগ => [নাম, আইকন, [slug => শিরোনাম]] */
    public const CATALOG = [
        'summary' => ['Summary', 'heroicon-o-presentation-chart-bar', ['overview' => 'One-page summary']],
        'sales' => ['Sales', 'heroicon-o-banknotes', [
            'daily' => 'Daily sales (POS vs online)', 'monthly' => 'Monthly sales (POS vs online)', 'hourly' => 'Sales by hour',
            'category' => 'Sales by category', 'product' => 'Sales by product', 'cashier' => 'Sales by cashier',
            'payment' => 'Sales by payment method', 'discount' => 'Discounts & coupons', 'cancelled' => 'Cancelled & returned',
            'area' => 'Sales by area',
        ]],
        'stock' => ['Stock', 'heroicon-o-archive-box', [
            'valuation' => 'Stock valuation', 'low' => 'Low stock', 'fast' => 'Fast movers', 'slow' => 'Slow movers',
            'expiry' => 'Expiring batches', 'damage' => 'Damage & weight loss', 'movement' => 'Stock movement',
        ]],
        'purchase' => ['Purchase', 'heroicon-o-shopping-bag', [
            'supplier' => 'Purchases by supplier', 'margin' => 'Margin by product', 'price' => 'Purchase price changes',
        ]],
        'customers' => ['Customers', 'heroicon-o-user-group', [
            'top' => 'Top customers', 'newrepeat' => 'New vs repeat', 'dues' => 'Customer dues (aging)', 'collections' => 'Due collections', 'inactive' => 'Inactive customers',
        ]],
        'delivery' => ['Delivery', 'heroicon-o-truck', [
            'time' => 'Delivery time', 'charge' => 'Delivery charge vs courier cost', 'free' => 'Minimum order & free delivery',
        ]],
        'money' => ['Money', 'heroicon-o-currency-bangladeshi', [
            'cash' => 'Daily cash', 'expenses' => 'Expenses by category', 'profit' => 'Daily profit', 'profitm' => 'Monthly profit',
        ]],
        'staff' => ['Staff', 'heroicon-o-identification', [
            'sales' => 'Sales by staff', 'attendance' => 'Attendance',
        ]],
    ];

    /** ক্যাশিয়ার (শুধু নিজের) যেগুলো দেখতে পারে */
    public const CASHIER_REPORTS = ['sales.daily', 'sales.hourly', 'sales.product', 'sales.cashier', 'sales.payment', 'money.cash'];

    public const LOST = [Order::CANCELLED, Order::RETURNED];

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    public function __construct(?string $from = null, ?string $to = null, private ?int $userId = null)
    {
        $this->from = CarbonImmutable::parse($from ?: now()->startOfMonth())->startOfDay();
        $this->to = CarbonImmutable::parse($to ?: now())->endOfDay();
        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to->startOfDay(), $this->from->endOfDay()];
        }
    }

    public function range(): array
    {
        return [$this->from, $this->to];
    }

    public static function exists(string $cat, string $slug): bool
    {
        return isset(self::CATALOG[$cat][2][$slug]);
    }

    public static function title(string $cat, string $slug): string
    {
        return self::CATALOG[$cat][2][$slug] ?? 'Report';
    }

    public function run(string $cat, string $slug): array
    {
        $m = $cat.ucfirst($slug);

        return method_exists($this, $m) ? $this->{$m}() : self::table([], []);
    }

    // ------------------------------------------------------------------ সাহায্যকারী

    private static function table(array $cols, array $rows, array $types = [], ?array $total = null, ?string $note = null): array
    {
        return ['cols' => $cols, 'types' => $types, 'rows' => array_values($rows), 'total' => $total, 'note' => $note];
    }

    /** সময়ের মধ্যের অর্ডার (ক্যাশিয়ার হলে শুধু নিজের) */
    private function orders(bool $validOnly = true): Builder
    {
        $q = \App\Support\Branches::apply(DB::table('orders'), 'orders.branch_id')->whereNull('orders.deleted_at')->whereBetween('orders.created_at', [$this->from, $this->to]);
        if ($validOnly) {
            $q->whereNotIn('orders.status', self::LOST);
        }
        if ($this->userId) {
            $q->where('orders.created_by', $this->userId);
        }

        return $q;
    }

    private static function sum(array $rows, array $keys, array $base): array
    {
        foreach ($keys as $k) {
            $base[$k] = round(array_sum(array_column($rows, $k)), 2);
        }

        return $base;
    }

    private static function pct(float $part, float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }

    /** দোকানের বিক্রি = Order::COUNTER_SOURCES (POS + shop invoice) */
    private const POS = "orders.source in ('pos', 'store')";

    /** নিট বিক্রি (বইয়ের Sales − ছাড়ের মতো): বিলের মোট − ডেলিভারি চার্জ − VAT (VAT দামের ভেতরে হোক বা বাইরে) */
    private const NET = '(orders.total - coalesce(orders.delivery_charge, 0) - coalesce(orders.vat_amount, 0))';

    /** বিক্রির সময়ের কেনা দাম; পুরনো লাইনে না থাকলে প্রোডাক্টের এখনকার কেনা দাম */
    private const COST = '(coalesce(oi.unit_cost, (select cost_price from products where products.id = oi.product_id), 0) * oi.qty)';

    /** অনুবাদযোগ্য নাম ({"en":..,"bn":..}) থেকে চলতি ভাষার লেখা */
    private static function name(mixed $v): string
    {
        $v = (string) $v;
        $j = str_starts_with($v, '{') ? json_decode($v, true) : null;
        if (! is_array($j)) {
            return $v;
        }

        return (string) ($j[app()->getLocale()] ?? $j['en'] ?? reset($j) ?: '');
    }

    // ------------------------------------------------------------------ ক. সারাংশ

    /** এক পাতার সারাংশ: কার্ডগুলো 'cards'-এ, সাথে ছোট টেবিল */
    public function summaryOverview(): array
    {
        $s = $this->orders()->selectRaw('count(*) n, coalesce(sum(total),0) sales, coalesce(sum('.self::NET.'),0) net, coalesce(sum(discount),0) disc,
            coalesce(sum(case when '.self::POS.' then total else 0 end),0) pos, sum(case when '.self::POS.' then 1 else 0 end) pos_n')->first();
        $cost = (float) $this->items()->selectRaw('coalesce(sum('.self::COST.'),0) c')->value('c');
        $lost = $this->orders(false)->whereIn('orders.status', self::LOST)->count();
        $exp = (float) \App\Support\Branches::apply(DB::table('expenses'), 'expenses.branch_id')->whereBetween('expense_date', [$this->from->toDateString(), $this->to->toDateString()])->sum('amount');
        $gross = (float) $s->net - $cost; // বইয়ের মতো: বিক্রি = বিল − ডেলিভারি চার্জ − VAT
        $stock = DB::table('products')->whereNull('deleted_at')->where('stock', '>', 0)->selectRaw('coalesce(sum(stock * cost_price),0) c, coalesce(sum(stock * coalesce(sale_price, price)),0) v')->first();
        $low = DB::table('products')->whereNull('deleted_at')->where('status', 'active')->whereColumn('stock', '<=', 'reorder_level')->count();
        $dues = array_sum(array_column($this->customersDues()['rows'], 'due'));
        $newC = DB::table('customers')->whereBetween('created_at', [$this->from, $this->to])->count();
        $payable = (float) DB::table('purchases')->where('status', 'received')->selectRaw('coalesce(sum('.\App\Models\Purchase::DUE_SQL.'),0) d')->value('d');

        // [নাম, মান, ধরন, ছোট লেখা, আইকন, রং] — ড্যাশবোর্ডের কার্ডের মতো
        $cards = [
            ['Sales', (float) $s->sales, 'money', (int) $s->n.' bills / orders · incl. delivery & VAT', 'heroicon-o-banknotes', 'green'],
            ['Shop (POS)', (float) $s->pos, 'money', (int) $s->pos_n.' bills', 'heroicon-o-calculator', 'blue'],
            ['Online', (float) $s->sales - (float) $s->pos, 'money', ((int) $s->n - (int) $s->pos_n).' orders', 'heroicon-o-globe-alt', 'purple'],
            ['Average bill', $s->n ? round((float) $s->sales / (int) $s->n) : 0, 'money', 'Discount ৳'.number_format((float) $s->disc), 'heroicon-o-receipt-percent', 'yellow'],
            ['Gross profit', round($gross, 2), 'money', 'Net sales ৳'.number_format((float) $s->net).' · margin '.(self::pct($gross, (float) $s->net) ?? 0).'%', 'heroicon-o-arrow-trending-up', 'green'],
            ['Expenses', $exp, 'money', 'From Expenses menu', 'heroicon-o-credit-card', 'pink'],
            ['Net profit', round($gross - $exp, 2), 'money', 'Before salaries and returned goods', 'heroicon-o-scale', $gross - $exp >= 0 ? 'green' : 'red'],
            ['Cancelled / returned', $lost, 'int', 'Orders in this period', 'heroicon-o-x-circle', 'red'],
            ['Stock value (cost)', round((float) $stock->c, 2), 'money', 'Sale value ৳'.number_format((float) $stock->v), 'heroicon-o-archive-box', 'blue'],
            ['Low stock items', $low, 'int', 'At or below reorder level', 'heroicon-o-exclamation-triangle', 'yellow'],
            ['Customer dues', round($dues, 2), 'money', 'Unpaid shop bills', 'heroicon-o-user-group', 'purple'],
            ['Supplier payable', round($payable, 2), 'money', 'Received purchases not paid', 'heroicon-o-truck', 'pink'],
            ['New customers', $newC, 'int', 'Joined in this period', 'heroicon-o-user-plus', 'blue'],
        ];

        $t = $this->salesCategory();
        $t['cards'] = $cards;
        $t['subtitle'] = 'Sales by category';

        return $t;
    }

    // ------------------------------------------------------------------ খ. বিক্রি

    private function posVsOnline(string $fmt): array
    {
        $rows = $this->orders()->selectRaw("DATE_FORMAT(orders.created_at, '$fmt') d,
            sum(case when ".self::POS.' then 1 else 0 end) pos_n, sum(case when '.self::POS.' then total else 0 end) pos,
            sum(case when '.self::POS.' then 0 else 1 end) web_n, sum(case when '.self::POS.' then 0 else total end) web, sum(total) total')
            ->groupBy('d')->orderBy('d')->get()
            ->map(fn ($r) => ['date' => $r->d, 'pos_n' => (int) $r->pos_n, 'pos' => (float) $r->pos, 'web_n' => (int) $r->web_n, 'web' => (float) $r->web, 'total' => (float) $r->total])->all();

        return self::table(
            ['date' => $fmt === '%Y-%m' ? 'Month' : 'Date', 'pos_n' => 'Shop bills', 'pos' => 'Shop sales', 'web_n' => 'Online orders', 'web' => 'Online sales', 'total' => 'Total'],
            $rows, ['date' => $fmt === '%Y-%m' ? 'month' : 'date', 'pos_n' => 'int', 'pos' => 'money', 'web_n' => 'int', 'web' => 'money', 'total' => 'money'],
            self::sum($rows, ['pos_n', 'pos', 'web_n', 'web', 'total'], ['date' => 'Total']),
        );
    }

    public function salesDaily(): array
    {
        return $this->posVsOnline('%Y-%m-%d');
    }

    public function salesMonthly(): array
    {
        return $this->posVsOnline('%Y-%m');
    }

    public function salesHourly(): array
    {
        $rows = $this->orders()->selectRaw('HOUR(orders.created_at) h, count(*) n, sum(total) s')->groupBy('h')->orderBy('h')->get()
            ->map(fn ($r) => ['hour' => sprintf('%02d:00 – %02d:59', $r->h, $r->h), 'n' => (int) $r->n, 'sales' => (float) $r->s, 'avg' => round((float) $r->s / max(1, (int) $r->n))])->all();

        return self::table(['hour' => 'Hour', 'n' => 'Bills / orders', 'sales' => 'Sales', 'avg' => 'Average bill'], $rows,
            ['n' => 'int', 'sales' => 'money', 'avg' => 'money'], self::sum($rows, ['n', 'sales'], ['hour' => 'Total', 'avg' => null]));
    }

    private function items(): Builder
    {
        return $this->orders()->join('order_items as oi', 'oi.order_id', '=', 'orders.id');
    }

    public function salesCategory(): array
    {
        $rows = $this->items()->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->leftJoin('categories as pc', 'pc.id', '=', 'c.parent_id')
            ->selectRaw("coalesce(pc.name, c.name, 'Uncategorised') cat, sum(oi.qty) qty, sum(oi.line_total) sales, sum(".self::COST.") cost")
            ->groupBy('cat')->orderByDesc('sales')->get()
            ->map(fn ($r) => ['category' => self::name($r->cat), 'qty' => (float) $r->qty, 'sales' => (float) $r->sales, 'profit' => round((float) $r->sales - (float) $r->cost, 2),
                'margin' => self::pct((float) $r->sales - (float) $r->cost, (float) $r->sales)])->all();

        $t = self::sum($rows, ['sales', 'profit'], ['category' => 'Total', 'qty' => null]);
        $t['margin'] = self::pct($t['profit'], $t['sales']);

        return self::table(['category' => 'Category', 'qty' => 'Qty', 'sales' => 'Sales', 'profit' => 'Gross profit', 'margin' => 'Margin %'], $rows,
            ['qty' => 'qty', 'sales' => 'money', 'profit' => 'money', 'margin' => 'pct'], $t, 'Item sales before order discount and delivery charge.');
    }

    public function salesProduct(): array
    {
        $rows = $this->items()->selectRaw('oi.product_name name, max(oi.unit) unit, sum(oi.qty) qty, sum(oi.line_total) sales, sum('.self::COST.') cost')
            ->groupBy('oi.product_name')->orderByDesc('sales')->limit(500)->get()
            ->map(fn ($r) => ['product' => self::name($r->name), 'unit' => $r->unit ?: 'pcs', 'qty' => (float) $r->qty, 'sales' => (float) $r->sales,
                'profit' => round((float) $r->sales - (float) $r->cost, 2), 'margin' => self::pct((float) $r->sales - (float) $r->cost, (float) $r->sales)])->all();

        $t = self::sum($rows, ['sales', 'profit'], ['product' => 'Total', 'unit' => '', 'qty' => null]);
        $t['margin'] = self::pct($t['profit'], $t['sales']);

        return self::table(['product' => 'Product', 'unit' => 'Unit', 'qty' => 'Qty', 'sales' => 'Sales', 'profit' => 'Gross profit', 'margin' => 'Margin %'], $rows,
            ['qty' => 'qty', 'sales' => 'money', 'profit' => 'money', 'margin' => 'pct'], $t);
    }

    public function salesCashier(): array
    {
        $rows = $this->orders(false)->whereIn('orders.source', Order::COUNTER_SOURCES)->leftJoin('users as u', 'u.id', '=', 'orders.created_by')
            ->selectRaw("coalesce(u.name, 'Unknown') who, sum(case when status not in (?, ?) then 1 else 0 end) n,
                sum(case when status not in (?, ?) then total else 0 end) s, sum(case when status not in (?, ?) then discount else 0 end) d,
                sum(case when status in (?, ?) then 1 else 0 end) lost", [...self::LOST, ...self::LOST, ...self::LOST, ...self::LOST])
            ->groupBy('who')->orderByDesc('s')->get()
            ->map(fn ($r) => ['cashier' => $r->who, 'n' => (int) $r->n, 'sales' => (float) $r->s, 'avg' => round((float) $r->s / max(1, (int) $r->n)), 'discount' => (float) $r->d, 'lost' => (int) $r->lost])->all();

        return self::table(['cashier' => 'Cashier', 'n' => 'Bills', 'sales' => 'Sales', 'avg' => 'Average bill', 'discount' => 'Discount given', 'lost' => 'Returned / voided'], $rows,
            ['n' => 'int', 'sales' => 'money', 'avg' => 'money', 'discount' => 'money', 'lost' => 'int'], self::sum($rows, ['n', 'sales', 'discount', 'lost'], ['cashier' => 'Total', 'avg' => null]));
    }

    public function salesPayment(): array
    {
        $labels = \App\Models\OrderPayment::METHODS + ['advance' => 'Repair advance', 'cod' => 'Cash on delivery', 'bkash' => 'bKash'];
        // দোকান/ম্যানুয়াল: আসলে নেয়া টাকা (order_payments); অনলাইন: অর্ডারের পেমেন্ট পদ্ধতি
        $shop = \App\Support\Branches::apply(DB::table('order_payments as op')->join('orders', 'orders.id', '=', 'op.order_id'), 'orders.branch_id')->whereNull('orders.deleted_at')
            ->whereBetween('op.created_at', [$this->from, $this->to])->whereNotIn('orders.status', self::LOST)
            ->when($this->userId, fn ($q) => $q->where('op.received_by', $this->userId))
            ->selectRaw('op.method m, count(*) n, sum(op.amount) a')->groupBy('m')->get();
        $web = $this->orders()->whereNotIn('orders.source', Order::COUNTER_SOURCES)->selectRaw('payment_method m, count(*) n, sum(total) a')->groupBy('m')->get();

        $rows = [];
        foreach ([['Shop (POS)', $shop], ['Online', $web]] as [$ch, $list]) {
            foreach ($list as $r) {
                $rows[] = ['channel' => $ch, 'method' => $labels[$r->m] ?? ucfirst((string) $r->m), 'n' => (int) $r->n, 'amount' => (float) $r->a];
            }
        }
        $all = array_sum(array_column($rows, 'amount'));
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['amount'], $all);
        }

        return self::table(['channel' => 'Channel', 'method' => 'Method', 'n' => 'Payments', 'amount' => 'Amount', 'share' => 'Share %'], $rows,
            ['n' => 'int', 'amount' => 'money', 'share' => 'pct'], self::sum($rows, ['n', 'amount'], ['channel' => 'Total', 'method' => '', 'share' => null]));
    }

    public function salesDiscount(): array
    {
        $rows = $this->orders()->where('discount', '>', 0)
            ->selectRaw("coalesce(nullif(coupon_code, ''), case when ".self::POS." then 'Shop discount' else 'Manual discount' end) k, count(*) n, sum(discount) d, sum(total) s")
            ->groupBy('k')->orderByDesc('d')->get()
            ->map(fn ($r) => ['coupon' => $r->k, 'n' => (int) $r->n, 'discount' => (float) $r->d, 'sales' => (float) $r->s, 'share' => self::pct((float) $r->d, (float) $r->s + (float) $r->d)])->all();

        return self::table(['coupon' => 'Coupon / type', 'n' => 'Orders', 'discount' => 'Discount', 'sales' => 'Sales after discount', 'share' => 'Discount %'], $rows,
            ['n' => 'int', 'discount' => 'money', 'sales' => 'money', 'share' => 'pct'], self::sum($rows, ['n', 'discount', 'sales'], ['coupon' => 'Total', 'share' => null]));
    }

    public function salesCancelled(): array
    {
        $rows = $this->orders(false)->whereIn('orders.status', self::LOST)->orderByDesc('orders.created_at')->limit(500)
            ->get(['order_no', 'created_at', 'source', 'name', 'phone', 'total', 'status', 'admin_note'])
            ->map(fn ($r) => ['order' => $r->order_no, 'date' => substr((string) $r->created_at, 0, 10), 'source' => Order::SOURCES[$r->source] ?? $r->source,
                'customer' => trim($r->name.' '.$r->phone), 'total' => (float) $r->total, 'status' => Order::STATUSES[$r->status] ?? $r->status, 'note' => (string) $r->admin_note])->all();

        return self::table(['order' => 'Order', 'date' => 'Date', 'source' => 'Source', 'customer' => 'Customer', 'total' => 'Amount', 'status' => 'Status', 'note' => 'Note'], $rows,
            ['date' => 'date', 'total' => 'money', 'status' => 'badge'], self::sum($rows, ['total'], ['order' => count($rows).' orders']));
    }

    public function salesArea(): array
    {
        $rows = $this->orders()->whereNotIn('orders.source', Order::COUNTER_SOURCES)
            ->selectRaw("coalesce(nullif(district, ''), 'Not set') d, coalesce(nullif(area, ''), nullif(upazila, ''), '—') a, count(*) n, sum(total) s, sum(delivery_charge) dc")
            ->groupBy('d', 'a')->orderByDesc('s')->limit(500)->get()
            ->map(fn ($r) => ['district' => $r->d, 'area' => $r->a, 'n' => (int) $r->n, 'sales' => (float) $r->s, 'charge' => (float) $r->dc])->all();

        return self::table(['district' => 'District', 'area' => 'Area', 'n' => 'Orders', 'sales' => 'Sales', 'charge' => 'Delivery charge'], $rows,
            ['n' => 'int', 'sales' => 'money', 'charge' => 'money'], self::sum($rows, ['n', 'sales', 'charge'], ['district' => 'Total', 'area' => '']), 'Online orders only.');
    }

    // ------------------------------------------------------------------ গ. স্টক

    private function products(): Builder
    {
        return DB::table('products as p')->whereNull('p.deleted_at')->leftJoin('categories as c', 'c.id', '=', 'p.category_id');
    }

    public function stockValuation(): array
    {
        $rows = $this->products()->leftJoin('categories as pc', 'pc.id', '=', 'c.parent_id')->where('p.stock', '>', 0)
            ->selectRaw("coalesce(pc.name, c.name, 'Uncategorised') cat, count(*) n, sum(p.stock * p.cost_price) cost, sum(p.stock * coalesce(p.sale_price, p.price)) val")
            ->groupBy('cat')->orderByDesc('cost')->get()
            ->map(fn ($r) => ['category' => self::name($r->cat), 'n' => (int) $r->n, 'cost' => round((float) $r->cost, 2), 'value' => round((float) $r->val, 2), 'profit' => round((float) $r->val - (float) $r->cost, 2)])->all();

        return self::table(['category' => 'Category', 'n' => 'Products in stock', 'cost' => 'Value at cost', 'value' => 'Value at sale price', 'profit' => 'Possible profit'], $rows,
            ['n' => 'int', 'cost' => 'money', 'value' => 'money', 'profit' => 'money'], self::sum($rows, ['n', 'cost', 'value', 'profit'], ['category' => 'Total']), 'Current stock (date filter not used).');
    }

    public function stockLow(): array
    {
        $rows = $this->products()->where('p.status', 'active')->whereColumn('p.stock', '<=', 'p.reorder_level')->orderBy('p.stock')->limit(500)
            ->get(['p.name', 'p.sku', 'c.name as cat', 'p.stock', 'p.reorder_level', 'p.unit', 'p.cost_price'])
            ->map(fn ($r) => ['product' => self::name($r->name), 'sku' => $r->sku, 'category' => self::name($r->cat), 'stock' => (float) $r->stock, 'reorder' => (float) $r->reorder_level, 'unit' => $r->unit ?: 'pcs',
                'need' => max(0, (float) $r->reorder_level * 2 - (float) $r->stock)])->all();

        return self::table(['product' => 'Product', 'sku' => 'SKU', 'category' => 'Category', 'stock' => 'In stock', 'reorder' => 'Reorder level', 'unit' => 'Unit', 'need' => 'Suggested order'], $rows,
            ['stock' => 'qty', 'reorder' => 'qty', 'need' => 'qty'], null, 'Suggested order = 2 × reorder level − stock.');
    }

    private function movers(bool $fast): array
    {
        $sold = $this->items()->selectRaw('oi.product_id, sum(oi.qty) q, sum(oi.line_total) s')->groupBy('oi.product_id');
        $days = max(1, $this->from->diffInDays($this->to) + 1);
        $q = $this->products()->leftJoinSub($sold, 'x', 'x.product_id', '=', 'p.id')->where('p.status', 'active')
            ->selectRaw('p.name, p.unit, p.stock, coalesce(x.q,0) q, coalesce(x.s,0) s');
        $fast ? $q->where('x.q', '>', 0)->orderByDesc('q') : $q->where('p.stock', '>', 0)->orderBy('q')->orderByDesc('p.stock');
        $rows = $q->limit(100)->get()->map(function ($r) use ($days) {
            $perDay = (float) $r->q / $days;

            return ['product' => self::name($r->name), 'unit' => $r->unit ?: 'pcs', 'qty' => (float) $r->q, 'sales' => (float) $r->s, 'stock' => (float) $r->stock,
                'cover' => $perDay > 0 ? (int) floor((float) $r->stock / $perDay) : null];
        })->all();

        return self::table(['product' => 'Product', 'unit' => 'Unit', 'qty' => 'Sold', 'sales' => 'Sales', 'stock' => 'In stock', 'cover' => 'Days of stock left'], $rows,
            ['qty' => 'qty', 'sales' => 'money', 'stock' => 'qty', 'cover' => 'int'], null, $fast ? 'Top 100 by quantity sold.' : '100 slowest items that still have stock.');
    }

    public function stockFast(): array
    {
        return $this->movers(true);
    }

    public function stockSlow(): array
    {
        return $this->movers(false);
    }

    public function stockExpiry(): array
    {
        $until = now()->addDays(60)->toDateString();
        $rows = DB::table('product_batches as b')->join('products as p', 'p.id', '=', 'b.product_id')->whereNull('p.deleted_at')
            ->where('b.qty_left', '>', 0)->whereNotNull('b.expiry_date')->where('b.expiry_date', '<=', $until)->orderBy('b.expiry_date')->limit(500)
            ->get(['p.name', 'b.batch_no', 'b.expiry_date', 'b.qty_left', 'b.unit_cost'])
            ->map(function ($r) {
                $left = (int) now()->startOfDay()->diffInDays(CarbonImmutable::parse($r->expiry_date), false);

                return ['product' => self::name($r->name), 'batch' => $r->batch_no, 'expiry' => $r->expiry_date, 'days' => $left < 0 ? 'Expired' : $left.' days',
                    'qty' => (float) $r->qty_left, 'value' => round((float) $r->qty_left * (float) $r->unit_cost, 2)];
            })->all();

        return self::table(['product' => 'Product', 'batch' => 'Batch', 'expiry' => 'Expiry date', 'days' => 'Left', 'qty' => 'Qty left', 'value' => 'Value at cost'], $rows,
            ['expiry' => 'date', 'days' => 'badge', 'qty' => 'qty', 'value' => 'money'], self::sum($rows, ['value'], ['product' => 'Total', 'qty' => null]), 'Expired or expiring in the next 60 days.');
    }

    private function moves(): Builder
    {
        return DB::table('stock_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')->whereBetween('m.created_at', [$this->from, $this->to]);
    }

    public function stockDamage(): array
    {
        $types = ['damage' => 'Damaged', 'adjustment' => 'Adjustment', 'count' => 'Stock count (weight loss)'];
        $rows = $this->moves()->whereIn('m.type', array_keys($types))->where('m.qty', '<', 0)->orderByDesc('m.created_at')->limit(1000)
            ->get(['m.created_at', 'p.name', 'p.unit', 'm.type', 'm.qty', 'm.unit_cost', 'p.cost_price', 'm.note'])
            ->map(fn ($r) => ['date' => substr((string) $r->created_at, 0, 10), 'product' => self::name($r->name), 'type' => $types[$r->type], 'qty' => abs((float) $r->qty), 'unit' => $r->unit ?: 'pcs',
                'value' => round(abs((float) $r->qty) * (float) ($r->unit_cost ?? $r->cost_price), 2), 'note' => (string) $r->note])->all();

        return self::table(['date' => 'Date', 'product' => 'Product', 'type' => 'Type', 'qty' => 'Qty lost', 'unit' => 'Unit', 'value' => 'Loss at cost', 'note' => 'Note'], $rows,
            ['date' => 'date', 'type' => 'badge', 'qty' => 'qty', 'value' => 'money'], self::sum($rows, ['value'], ['date' => 'Total', 'qty' => null]));
    }

    public function stockMovement(): array
    {
        $in = "sum(case when m.type in ('purchase','opening','transfer_in','return') then m.qty else 0 end)";
        $rows = $this->moves()->selectRaw("p.name, p.unit, p.stock,
                $in inq, sum(case when m.type in ('sale','sale_cancel') then m.qty else 0 end) sold,
                sum(case when m.type in ('damage','adjustment','count','manual','supplier_return','transfer_out') then m.qty else 0 end) adj, sum(m.qty) net")
            ->groupBy('p.id', 'p.name', 'p.unit', 'p.stock')->orderBy('p.name')->limit(1000)->get()
            ->map(fn ($r) => ['product' => self::name($r->name), 'unit' => $r->unit ?: 'pcs', 'in' => (float) $r->inq, 'sold' => -(float) $r->sold, 'adj' => (float) $r->adj, 'net' => (float) $r->net, 'stock' => (float) $r->stock])->all();

        return self::table(['product' => 'Product', 'unit' => 'Unit', 'in' => 'Received', 'sold' => 'Sold (net)', 'adj' => 'Adjusted / damaged', 'net' => 'Net change', 'stock' => 'Stock now'], $rows,
            ['in' => 'qty', 'sold' => 'qty', 'adj' => 'qty', 'net' => 'qty', 'stock' => 'qty']);
    }

    // ------------------------------------------------------------------ ঘ. কেনা

    private function purchases(): Builder
    {
        return DB::table('purchases as pu')->where('pu.status', 'received')->whereBetween('pu.purchase_date', [$this->from->toDateString(), $this->to->toDateString()]);
    }

    public function purchaseSupplier(): array
    {
        $rows = $this->purchases()->leftJoin('suppliers as s', 's.id', '=', 'pu.supplier_id')
            ->selectRaw("coalesce(s.name, 'No supplier') sup, count(*) n, sum(pu.total) t, sum(pu.paid) pd")->groupBy('sup')->orderByDesc('t')->get()
            ->map(fn ($r) => ['supplier' => $r->sup, 'n' => (int) $r->n, 'total' => (float) $r->t, 'paid' => (float) $r->pd, 'due' => round((float) $r->t - (float) $r->pd, 2)])->all();

        return self::table(['supplier' => 'Supplier', 'n' => 'Purchases', 'total' => 'Total', 'paid' => 'Paid', 'due' => 'Due'], $rows,
            ['n' => 'int', 'total' => 'money', 'paid' => 'money', 'due' => 'money'], self::sum($rows, ['n', 'total', 'paid', 'due'], ['supplier' => 'Total']), 'Received purchases by purchase date.');
    }

    public function purchaseMargin(): array
    {
        $bought = $this->purchases()->join('purchase_items as i', 'i.purchase_id', '=', 'pu.id')
            ->selectRaw('i.product_id, sum(i.qty) q, sum(i.line_total) / nullif(sum(i.qty),0) c')->groupBy('i.product_id');
        $rows = DB::table('products as p')->whereNull('p.deleted_at')->joinSub($bought, 'b', 'b.product_id', '=', 'p.id')
            ->orderBy('p.name')->limit(1000)->get(['p.name', 'p.unit', 'p.price', 'p.sale_price', 'b.q', 'b.c'])
            ->map(function ($r) {
                $price = (float) ($r->sale_price ?: $r->price);

                return ['product' => self::name($r->name), 'unit' => $r->unit ?: 'pcs', 'qty' => (float) $r->q, 'cost' => round((float) $r->c, 2), 'price' => $price,
                    'profit' => round($price - (float) $r->c, 2), 'margin' => self::pct($price - (float) $r->c, $price)];
            })->all();

        return self::table(['product' => 'Product', 'unit' => 'Unit', 'qty' => 'Qty bought', 'cost' => 'Avg buy price', 'price' => 'Sale price now', 'profit' => 'Profit per unit', 'margin' => 'Margin %'], $rows,
            ['qty' => 'qty', 'cost' => 'money', 'price' => 'money', 'profit' => 'money', 'margin' => 'pct']);
    }

    public function purchasePrice(): array
    {
        $items = $this->purchases()->join('purchase_items as i', 'i.purchase_id', '=', 'pu.id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->orderBy('pu.purchase_date')->orderBy('pu.id')->get(['p.name', 'p.unit', 'pu.purchase_date', 'i.unit_cost'])->groupBy('name');
        $rows = [];
        foreach ($items as $name => $list) {
            $first = (float) $list->first()->unit_cost;
            $last = (float) $list->last()->unit_cost;
            if ($list->count() < 2 || abs($last - $first) < 0.005) {
                continue;
            }
            $rows[] = ['product' => self::name($name), 'unit' => $list->first()->unit ?: 'pcs', 'first_date' => $list->first()->purchase_date, 'first' => $first,
                'last_date' => $list->last()->purchase_date, 'last' => $last, 'change' => round($last - $first, 2), 'pct' => self::pct($last - $first, $first)];
        }
        usort($rows, fn ($a, $b) => abs($b['pct'] ?? 0) <=> abs($a['pct'] ?? 0));

        return self::table(['product' => 'Product', 'unit' => 'Unit', 'first_date' => 'First buy', 'first' => 'Price then', 'last_date' => 'Last buy', 'last' => 'Price now', 'change' => 'Change', 'pct' => 'Change %'], $rows,
            ['first_date' => 'date', 'first' => 'money', 'last_date' => 'date', 'last' => 'money', 'change' => 'money', 'pct' => 'pct'], null, 'Only products whose buying price changed in this period.');
    }

    // ------------------------------------------------------------------ ঙ. কাস্টমার

    public function customersTop(): array
    {
        $rows = $this->orders()->whereNotNull('orders.customer_id')->join('customers as c', 'c.id', '=', 'orders.customer_id')
            ->where('c.phone', '!=', '00000000000')
            ->selectRaw('c.name, c.phone, count(*) n, sum(orders.total) s, max(orders.created_at) last')->groupBy('c.id', 'c.name', 'c.phone')
            ->orderByDesc('s')->limit(100)->get()
            ->map(fn ($r) => ['customer' => $r->name, 'phone' => $r->phone, 'n' => (int) $r->n, 'sales' => (float) $r->s, 'avg' => round((float) $r->s / max(1, (int) $r->n)), 'last' => substr((string) $r->last, 0, 10)])->all();

        return self::table(['customer' => 'Customer', 'phone' => 'Phone', 'n' => 'Orders', 'sales' => 'Spent', 'avg' => 'Average order', 'last' => 'Last order'], $rows,
            ['n' => 'int', 'sales' => 'money', 'avg' => 'money', 'last' => 'date'], null, 'Top 100. Walk-in customers are not counted.');
    }

    public function customersNewrepeat(): array
    {
        $first = \App\Support\Branches::apply(DB::table('orders'), 'orders.branch_id')->whereNull('deleted_at')->whereNotIn('status', self::LOST)->whereNotNull('customer_id')
            ->selectRaw('customer_id, min(created_at) f')->groupBy('customer_id');
        $rows = $this->orders()->joinSub($first, 'x', 'x.customer_id', '=', 'orders.customer_id')
            ->join('customers as c', 'c.id', '=', 'orders.customer_id')->where('c.phone', '!=', '00000000000')
            ->selectRaw("case when x.f >= ? then 'New customers' else 'Repeat customers' end t, count(distinct orders.customer_id) cu, count(*) n, sum(orders.total) s", [$this->from])
            ->groupBy('t')->orderBy('t')->get()
            ->map(fn ($r) => ['type' => $r->t, 'customers' => (int) $r->cu, 'n' => (int) $r->n, 'sales' => (float) $r->s, 'avg' => round((float) $r->s / max(1, (int) $r->n))])->all();

        return self::table(['type' => 'Type', 'customers' => 'Customers', 'n' => 'Orders', 'sales' => 'Sales', 'avg' => 'Average order'], $rows,
            ['customers' => 'int', 'n' => 'int', 'sales' => 'money', 'avg' => 'money'], self::sum($rows, ['customers', 'n', 'sales'], ['type' => 'Total', 'avg' => null]),
            'New = first order inside this period. Walk-in customers are not counted.');
    }

    /** দোকানের বাকি বিল: আজ পর্যন্ত (তারিখ ফিল্টার লাগে না) */
    public function customersDues(): array
    {
        // ওয়ালেট বাদ: ওয়ালেটের টাকা orders.wallet_used-এ (Order::posDue / DueBook-এর মতো); ফেরত মালের দামও বাদ
        $paid = DB::table('order_payments')->where('method', '!=', 'wallet')->selectRaw('order_id, sum(amount) a')->groupBy('order_id');
        $rows = \App\Support\Branches::apply(DB::table('orders'), 'orders.branch_id')->whereNull('orders.deleted_at')->whereIn('orders.payment_status', ['partial', 'unpaid'])
            ->whereIn('orders.source', Order::COUNTER_SOURCES)->whereNotIn('orders.status', self::LOST)
            ->leftJoinSub($paid, 'pd', 'pd.order_id', '=', 'orders.id')->leftJoinSub(Order::returnCreditSql(), 'rc', 'rc.order_id', '=', 'orders.id')->leftJoin('customers as c', 'c.id', '=', 'orders.customer_id')
            ->get(['c.id', 'c.name', 'c.phone', 'orders.created_at', 'orders.total', 'orders.wallet_used', 'pd.a', 'rc.credit'])
            ->groupBy('id')->map(function ($list) {
                $r = ['customer' => $list->first()->name ?? 'Unknown', 'phone' => $list->first()->phone, 'bills' => 0, 'due' => 0.0, 'b30' => 0.0, 'b60' => 0.0, 'b90' => 0.0, 'b90p' => 0.0];
                foreach ($list as $o) {
                    $due = round((float) $o->total - (float) $o->wallet_used - (float) $o->a - (float) $o->credit, 2);
                    if ($due <= 0) {
                        continue;
                    }
                    $age = now()->diffInDays($o->created_at, true);
                    $k = $age <= 30 ? 'b30' : ($age <= 60 ? 'b60' : ($age <= 90 ? 'b90' : 'b90p'));
                    $r['bills']++;
                    $r['due'] += $due;
                    $r[$k] += $due;
                }

                return $r;
            })->filter(fn ($r) => $r['due'] > 0)->sortByDesc('due')->values()->all();

        return self::table(['customer' => 'Customer', 'phone' => 'Phone', 'bills' => 'Bills', 'due' => 'Total due', 'b30' => '0–30 days', 'b60' => '31–60 days', 'b90' => '61–90 days', 'b90p' => 'Over 90 days'], $rows,
            ['bills' => 'int', 'due' => 'money', 'b30' => 'money', 'b60' => 'money', 'b90' => 'money', 'b90p' => 'money'],
            self::sum($rows, ['bills', 'due', 'b30', 'b60', 'b90', 'b90p'], ['customer' => 'Total', 'phone' => '']), 'Unpaid shop bills as of today (date filter not used).');
    }

    /** Due book: সময়ের মধ্যে বাকি আদায় — দিন অনুযায়ী, পদ্ধতিসহ */
    public function customersCollections(): array
    {
        $rows = \App\Support\Branches::applyOrders(DB::table('order_payments'), 'order_payments.order_id')->where('is_due_collection', true)
            ->whereBetween('order_payments.created_at', [$this->from, $this->to])
            ->selectRaw('date(order_payments.created_at) d, count(*) n, sum(amount) total, '
                ."sum(case when method = 'cash' then amount else 0 end) cash, sum(case when method <> 'cash' then amount else 0 end) other")
            ->groupByRaw('date(order_payments.created_at)')->orderBy('d')->get()
            ->map(fn ($r) => ['date' => (string) $r->d, 'n' => (int) $r->n, 'cash' => (float) $r->cash, 'other' => (float) $r->other, 'total' => (float) $r->total])->all();

        return self::table(['date' => 'Date', 'n' => 'Payments', 'cash' => 'Cash', 'other' => 'bKash / card / other', 'total' => 'Collected'], $rows,
            ['date' => 'date', 'n' => 'int', 'cash' => 'money', 'other' => 'money', 'total' => 'money'],
            self::sum($rows, ['n', 'cash', 'other', 'total'], ['date' => 'Total']), 'Money received against earlier due bills (POS due collection and Due book).');
    }

    public function customersInactive(): array
    {
        $cut = $this->to->subDays(60);
        $rows = \App\Support\Branches::apply(DB::table('orders'), 'orders.branch_id')->whereNull('deleted_at')->whereNotIn('status', self::LOST)->whereNotNull('customer_id')
            ->join('customers as c', 'c.id', '=', 'orders.customer_id')->where('c.phone', '!=', '00000000000')
            ->selectRaw('c.name, c.phone, count(*) n, sum(orders.total) s, max(orders.created_at) last')->groupBy('c.id', 'c.name', 'c.phone')
            ->havingRaw('max(orders.created_at) < ?', [$cut])->orderByDesc('s')->limit(500)->get()
            ->map(fn ($r) => ['customer' => $r->name, 'phone' => $r->phone, 'last' => substr((string) $r->last, 0, 10),
                'days' => (int) CarbonImmutable::parse($r->last)->diffInDays($this->to, true), 'n' => (int) $r->n, 'sales' => (float) $r->s])->all();

        return self::table(['customer' => 'Customer', 'phone' => 'Phone', 'last' => 'Last order', 'days' => 'Days since', 'n' => 'Orders (all time)', 'sales' => 'Spent (all time)'], $rows,
            ['last' => 'date', 'days' => 'int', 'n' => 'int', 'sales' => 'money'], null, 'No order in the 60 days before the end date — good list for an SMS offer.');
    }

    // ------------------------------------------------------------------ চ. ডেলিভারি

    private function delivered(): Builder
    {
        return $this->orders()->whereNotIn('orders.source', Order::COUNTER_SOURCES)->whereNotNull('orders.delivered_at');
    }

    public function deliveryTime(): array
    {
        $rows = $this->delivered()->selectRaw("coalesce(nullif(area_type, ''), 'Not set') t, count(*) n,
                avg(TIMESTAMPDIFF(MINUTE, orders.created_at, orders.delivered_at)) total_m,
                avg(case when shipped_at is not null then TIMESTAMPDIFF(MINUTE, orders.shipped_at, orders.delivered_at) end) road_m")
            ->groupBy('t')->orderBy('t')->get()
            ->map(fn ($r) => ['zone' => ucwords(str_replace('_', ' ', $r->t)), 'n' => (int) $r->n, 'total' => round((float) $r->total_m / 60, 1), 'road' => $r->road_m === null ? null : round((float) $r->road_m / 60, 1)])->all();

        return self::table(['zone' => 'Area type', 'n' => 'Delivered', 'total' => 'Order → delivered (hours)', 'road' => 'Shipped → delivered (hours)'], $rows,
            ['n' => 'int', 'total' => 'qty', 'road' => 'qty'], null, 'Average hours, online orders delivered in this period.');
    }

    public function deliveryCharge(): array
    {
        $rows = $this->orders()->whereNotIn('orders.source', Order::COUNTER_SOURCES)->join('shipments as s', 's.order_id', '=', 'orders.id')
            ->selectRaw("coalesce(nullif(s.courier_name, ''), s.courier) c, count(*) n, sum(orders.delivery_charge) ch, sum(s.delivery_fee) fee")
            ->groupBy('c')->orderByDesc('n')->get()
            ->map(fn ($r) => ['courier' => ucfirst((string) $r->c), 'n' => (int) $r->n, 'charged' => (float) $r->ch, 'fee' => (float) $r->fee, 'diff' => round((float) $r->ch - (float) $r->fee, 2)])->all();

        return self::table(['courier' => 'Courier', 'n' => 'Parcels', 'charged' => 'Charged to customers', 'fee' => 'Courier cost', 'diff' => 'Gain / loss'], $rows,
            ['n' => 'int', 'charged' => 'money', 'fee' => 'money', 'diff' => 'money'], self::sum($rows, ['n', 'charged', 'fee', 'diff'], ['courier' => 'Total']));
    }

    public function deliveryFree(): array
    {
        $rows = $this->orders()->whereNotIn('orders.source', Order::COUNTER_SOURCES)
            ->selectRaw("case when delivery_charge > 0 then 'Paid delivery' else 'Free delivery' end t, count(*) n, sum(subtotal) sub, sum(delivery_charge) dc, sum(total) s")
            ->groupBy('t')->orderBy('t')->get()
            ->map(fn ($r) => ['type' => $r->t, 'n' => (int) $r->n, 'basket' => round((float) $r->sub / max(1, (int) $r->n)), 'charge' => (float) $r->dc, 'sales' => (float) $r->s])->all();
        $set = app(\App\Services\Settings\SettingsRepository::class);
        $min = (float) $set->get(\App\Services\Order\PriceCalculator::MIN_ORDER, 0);
        $free = (float) $set->get(\App\Services\Order\PriceCalculator::FREE_OVER, 0);

        return self::table(['type' => 'Type', 'n' => 'Orders', 'basket' => 'Average basket', 'charge' => 'Delivery charge', 'sales' => 'Sales'], $rows,
            ['n' => 'int', 'basket' => 'money', 'charge' => 'money', 'sales' => 'money'], self::sum($rows, ['n', 'charge', 'sales'], ['type' => 'Total', 'basket' => null]),
            'Current settings: minimum order ৳'.number_format($min).', free delivery over ৳'.number_format($free).' (0 = off).');
    }

    // ------------------------------------------------------------------ ছ. টাকা

    public function moneyCash(): array
    {
        $by = fn ($q, $col) => $q->selectRaw("DATE($col) d, sum(amount) a")->groupBy('d')->pluck('a', 'd');
        $cashIn = $by(\App\Support\Branches::applyOrders(DB::table('order_payments'), 'order_payments.order_id')->where('method', 'cash')->whereBetween('created_at', [$this->from, $this->to])
            ->when($this->userId, fn ($q) => $q->where('received_by', $this->userId)), 'created_at');
        $moves = DB::table('pos_cash_movements')
            ->when(\App\Support\Branches::filterIds() !== null, fn ($q) => $q->whereIn('pos_session_id', DB::table('pos_sessions')->select('id')->whereIn('branch_id', \App\Support\Branches::filterIds())))
            ->whereBetween('created_at', [$this->from, $this->to])->when($this->userId, fn ($q) => $q->where('user_id', $this->userId));
        $in = $by((clone $moves)->where('type', 'in'), 'created_at');
        // POS থেকে দেয়া খরচ "Cash expenses"-এ আছে — দুইবার না গুনতে (নিজের রিপোর্টে খরচের কলাম নেই, তাই সেখানে থাকে)
        $out = $by((clone $moves)->where('type', 'out')->when(! $this->userId, fn ($q) => $q->whereNull('expense_id')), 'created_at');
        $exp = $this->userId ? collect() : \App\Support\Branches::apply(DB::table('expenses'), 'expenses.branch_id')->where('method', 'cash')->whereBetween('expense_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->selectRaw('expense_date d, sum(amount) a')->groupBy('d')->pluck('a', 'd');

        $days = collect([$cashIn, $in, $out, $exp])->flatMap(fn ($c) => array_keys($c->all()))->map(fn ($d) => substr((string) $d, 0, 10))->unique()->sort()->values();
        $rows = $days->map(fn ($d) => ['date' => $d, 'sales' => (float) ($cashIn[$d] ?? 0), 'in' => (float) ($in[$d] ?? 0), 'out' => (float) ($out[$d] ?? 0), 'exp' => (float) ($exp[$d] ?? 0)])
            ->map(fn ($r) => $r + ['net' => round($r['sales'] + $r['in'] - $r['out'] - $r['exp'], 2)])->all();

        return self::table(['date' => 'Date', 'sales' => 'Cash from sales', 'in' => 'Cash in (drawer)', 'out' => 'Cash out (drawer)', 'exp' => 'Cash expenses', 'net' => 'Net cash'], $rows,
            ['date' => 'date', 'sales' => 'money', 'in' => 'money', 'out' => 'money', 'exp' => 'money', 'net' => 'money'], self::sum($rows, ['sales', 'in', 'out', 'exp', 'net'], ['date' => 'Total']));
    }

    public function moneyExpenses(): array
    {
        $rows = \App\Support\Branches::apply(DB::table('expenses as e'), 'e.branch_id')->leftJoin('expense_categories as c', 'c.id', '=', 'e.expense_category_id')
            ->whereBetween('e.expense_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->selectRaw("coalesce(c.name, 'Other') cat, count(*) n, sum(e.amount) a")->groupBy('cat')->orderByDesc('a')->get()
            ->map(fn ($r) => ['category' => self::name($r->cat), 'n' => (int) $r->n, 'amount' => (float) $r->a])->all();
        $all = array_sum(array_column($rows, 'amount'));
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['amount'], $all);
        }

        return self::table(['category' => 'Category', 'n' => 'Entries', 'amount' => 'Amount', 'share' => 'Share %'], $rows,
            ['n' => 'int', 'amount' => 'money', 'share' => 'pct'], self::sum($rows, ['n', 'amount'], ['category' => 'Total', 'share' => null]));
    }

    private function profit(string $fmt): array
    {
        $sales = $this->orders()->selectRaw("DATE_FORMAT(orders.created_at, '$fmt') d, sum(".self::NET.") s")->groupBy('d')->pluck('s', 'd');
        $cost = $this->items()->selectRaw("DATE_FORMAT(orders.created_at, '$fmt') d, sum(".self::COST.") c")->groupBy('d')->pluck('c', 'd');
        $exp = \App\Support\Branches::apply(DB::table('expenses'), 'expenses.branch_id')->whereBetween('expense_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->selectRaw("DATE_FORMAT(expense_date, '$fmt') d, sum(amount) a")->groupBy('d')->pluck('a', 'd');
        $keys = collect([$sales, $exp])->flatMap(fn ($c) => array_keys($c->all()))->unique()->sort()->values();
        $rows = $keys->map(function ($d) use ($sales, $cost, $exp) {
            $s = (float) ($sales[$d] ?? 0);
            $g = round($s - (float) ($cost[$d] ?? 0), 2);
            $e = (float) ($exp[$d] ?? 0);

            return ['date' => $d, 'sales' => $s, 'cost' => (float) ($cost[$d] ?? 0), 'gross' => $g, 'exp' => $e, 'net' => round($g - $e, 2), 'margin' => self::pct($g - $e, $s)];
        })->all();
        $t = self::sum($rows, ['sales', 'cost', 'gross', 'exp', 'net'], ['date' => 'Total']);
        $t['margin'] = self::pct($t['net'], $t['sales']);

        return self::table(['date' => $fmt === '%Y-%m' ? 'Month' : 'Date', 'sales' => 'Net sales', 'cost' => 'Product cost', 'gross' => 'Gross profit', 'exp' => 'Expenses', 'net' => 'Net profit', 'margin' => 'Net margin %'], $rows,
            ['date' => $fmt === '%Y-%m' ? 'month' : 'date', 'sales' => 'money', 'cost' => 'money', 'gross' => 'money', 'exp' => 'money', 'net' => 'money', 'margin' => 'pct'], $t,
            'Net sales = bill total minus delivery charge and VAT (as in the books). Cost = buying price saved on each sold item. Salaries paid from Payroll and partly returned goods are not taken off here; see Accounting → Profit & loss for the full books.');
    }

    public function moneyProfit(): array
    {
        return $this->profit('%Y-%m-%d');
    }

    public function moneyProfitm(): array
    {
        return $this->profit('%Y-%m');
    }

    // ------------------------------------------------------------------ জ. কর্মচারী

    public function staffSales(): array
    {
        $rows = $this->orders(false)->leftJoin('users as u', 'u.id', '=', 'orders.created_by')
            ->selectRaw("coalesce(u.name, 'Customer (online)') who,
                sum(case when status not in (?, ?) and orders.source in ('pos', 'store') then 1 else 0 end) pos_n,
                sum(case when status not in (?, ?) and orders.source not in ('pos', 'store') then 1 else 0 end) web_n,
                sum(case when status not in (?, ?) then total else 0 end) s, sum(case when status in (?, ?) then 1 else 0 end) lost",
                [...self::LOST, ...self::LOST, ...self::LOST, ...self::LOST])
            ->groupBy('who')->orderByDesc('s')->get()
            ->map(fn ($r) => ['staff' => $r->who, 'pos_n' => (int) $r->pos_n, 'web_n' => (int) $r->web_n, 'sales' => (float) $r->s, 'lost' => (int) $r->lost])->all();

        return self::table(['staff' => 'Staff', 'pos_n' => 'Shop bills', 'web_n' => 'Orders entered', 'sales' => 'Sales', 'lost' => 'Cancelled / returned'], $rows,
            ['pos_n' => 'int', 'web_n' => 'int', 'sales' => 'money', 'lost' => 'int'], self::sum($rows, ['pos_n', 'web_n', 'sales', 'lost'], ['staff' => 'Total']));
    }

    public function staffAttendance(): array
    {
        $cols = ['present', 'late', 'half_day', 'absent', 'leave'];
        $sel = implode(', ', array_map(fn ($s) => "sum(case when a.status = '$s' then 1 else 0 end) as s_$s", $cols));
        $range = [$this->from->toDateString(), $this->to->toDateString()];
        // Late in / Early out (মালিক 2026-12-24): সময় থেকে — Settings → General → HR
        app(\App\Services\Hrm\Roster::class)->load(DB::table('employees')->pluck('id')->all(), $range[0], $range[1]);
        $times = DB::table('attendances')->whereBetween('date', $range)->get(['employee_id', 'date', 'check_in', 'check_out'])->groupBy('employee_id')
            ->map(fn ($g) => [
                'late_in' => $g->filter(fn ($a) => \App\Services\Hrm\HrService::lateMinutes($a->check_in, \App\Services\Hrm\HrService::shiftOf($a->employee_id, $a->date)) > 0)->count(),
                'early_out' => $g->filter(fn ($a) => \App\Services\Hrm\HrService::earlyMinutes($a->check_out, $a->date, \App\Services\Hrm\HrService::shiftOf($a->employee_id, $a->date)) > 0)->count(),
            ]);
        $rows = DB::table('attendances as a')->join('employees as e', 'e.id', '=', 'a.employee_id')
            ->whereBetween('a.date', $range)
            ->selectRaw("e.id, e.name, $sel")->groupBy('e.id', 'e.name')->orderBy('e.name')->get()
            ->map(fn ($r) => ['employee' => $r->name] + collect($cols)->mapWithKeys(fn ($c) => [$c => (int) $r->{'s_'.$c}])->all()
                + ($times[$r->id] ?? ['late_in' => 0, 'early_out' => 0]))->all();
        $all = [...$cols, 'late_in', 'early_out'];

        return self::table(['employee' => 'Employee', 'present' => 'Present', 'late' => 'Late', 'half_day' => 'Half day', 'absent' => 'Absent', 'leave' => 'On leave', 'late_in' => 'Late in', 'early_out' => 'Early out'], $rows,
            array_fill_keys($all, 'int'), self::sum($rows, $all, ['employee' => 'Total']));
    }

    // ------------------------------------------------------------------ এক্সপোর্ট

    /** পেজ আর A4 প্রিন্ট দুই জায়গায় একই ফরম্যাট */
    public static function format(mixed $v, ?string $type): string
    {
        if ($v === null) {
            return '—';
        }
        if ($v === '') {
            return '';
        }

        return (string) match ($type) {
            'money' => ($v < 0 ? '−' : '').'৳'.number_format(abs((float) $v), fmod((float) $v, 1) ? 2 : 0),
            'qty' => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'),
            'int' => number_format((float) $v),
            'pct' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%',
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v) ? CarbonImmutable::parse($v)->format('d M Y') : $v,
            'month' => preg_match('/^\d{4}-\d{2}$/', (string) $v) ? CarbonImmutable::parse($v.'-01')->format('M Y') : $v,
            default => $v,
        };
    }

    public static function isNumeric(?string $type): bool
    {
        return in_array($type, ['money', 'qty', 'int', 'pct'], true);
    }

    /** ব্যাজের রং: লেখা দেখে */
    public static function badgeTone(mixed $v): string
    {
        $s = strtolower((string) $v);
        if (preg_match('/expired|cancel|damag/', $s)) {
            return 'red';
        }
        if (preg_match('/return|adjust|weight|count/', $s)) {
            return 'amber';
        }
        if (preg_match('/^(\d+) days?$/', $s, $m)) {
            return (int) $m[1] <= 15 ? 'amber' : 'green';
        }

        return 'gray';
    }

    /** মোটের সারির প্রথম ৪টা সংখ্যা (শতাংশ বাদ) */
    public static function kpis(array $t): array
    {
        $out = [];
        foreach ($t['cols'] as $k => $label) {
            $type = $t['types'][$k] ?? null;
            if (count($out) < 4 && $t['total'] && self::isNumeric($type) && $type !== 'pct' && ($t['total'][$k] ?? null) !== null) {
                $out[] = [$label, self::format($t['total'][$k], $type)];
            }
        }

        return $out;
    }

    /** CSV/Excel-এর জন্য: শিরোনাম সারি + ডাটা + মোট */
    public static function matrix(array $t): array
    {
        $keys = array_keys($t['cols']);
        $out = [array_values($t['cols'])];
        foreach ($t['rows'] as $r) {
            $out[] = array_map(fn ($k) => $r[$k] ?? '', $keys);
        }
        if ($t['total']) {
            $out[] = array_map(fn ($k) => $t['total'][$k] ?? '', $keys);
        }

        return $out;
    }
}
