<?php

namespace App\Services\Report;

use App\Filament\Pages\StockLevels;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** অ্যাডমিন ড্যাশবোর্ড (UI.md §৩.ক) — সব সংখ্যা আসল ডাটাবেজ থেকে */
class DashboardData
{
    public const RANGES = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', 'month' => 'This month'];
    public const PERIODS = ['week' => 'This Week', 'month' => 'This Month', 'last_month' => 'Last Month', 'year' => 'This Year'];
    public const READY = [Order::CONFIRMED];
    public const LOST = [Order::CANCELLED, Order::RETURNED];

    /** স্যাম্পলের ডোনাটের রং */
    public const SOURCE_COLORS = [
        Order::SOURCE_WEBSITE => 'brand', Order::SOURCE_LANDING => '#F4719E', Order::SOURCE_WHATSAPP => '#6FD58E',
        Order::SOURCE_FACEBOOK => '#2F86F0', Order::SOURCE_PHONE => '#F8C84E', Order::SOURCE_ADMIN => '#A882F3',
        Order::SOURCE_POS => '#14B8A6', Order::SOURCE_SUBSCRIPTION => '#0F766E',
        Order::SOURCE_FIELD => '#B45309',
        Order::SOURCE_STORE => '#1D4ED8',
    ];

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable} [from, to, prevFrom, prevTo] */
    public static function range(string $key): array
    {
        $now = CarbonImmutable::now();
        [$from, $to] = match ($key) {
            'yesterday' => [$now->subDay()->startOfDay(), $now->subDay()->endOfDay()],
            '7d' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            'month' => [$now->startOfMonth(), $now->endOfDay()],
            default => [$now->startOfDay(), $now->endOfDay()],
        };
        $len = $from->diffInSeconds($to) + 1;

        return [$from, $to, $from->subSeconds((int) $len), $from->subSecond()];
    }

    public static function pct(float $now, float $prev): ?float
    {
        if ($prev <= 0) {
            return $now > 0 ? 100.0 : null;
        }

        return round(($now - $prev) / $prev * 100, 1);
    }

    private static function sales($q): float
    {
        return (float) $q->whereNotIn('status', self::LOST)->sum('total');
    }

    public function cards(string $range): array
    {
        [$f, $t, $pf, $pt] = self::range($range);
        $o = fn ($a, $b) => Order::query()->whereBetween('created_at', [$a, $b]);
        $became = fn (string $status, $a, $b) => \App\Support\Branches::applyOrders(DB::table('order_status_histories'), 'order_status_histories.order_id')->where('to_status', $status)->whereBetween('created_at', [$a, $b])->count();
        $delivered = fn ($a, $b) => Order::query()->whereBetween('delivered_at', [$a, $b])->count();

        $orders = $o($f, $t)->count();
        $prevOrders = $o($pf, $pt)->count();
        $sales = self::sales($o($f, $t));
        $prevSales = self::sales($o($pf, $pt));
        $toShip = Order::whereIn('status', self::READY)->count();
        $readyNow = $became(Order::CONFIRMED, $f, $t);
        $readyPrev = $became(Order::CONFIRMED, $pf, $pt);
        $del = $delivered($f, $t);
        $delPrev = $delivered($pf, $pt);
        $customers = Customer::count();
        $newThisMonth = Customer::where('created_at', '>=', now()->startOfMonth())->count();
        $newLastMonth = Customer::whereBetween('created_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])->count();

        $vs = $range === 'today' ? 'vs yesterday' : 'vs previous period';
        $prefix = $range === 'today' ? "Today's " : '';

        // শুধু দোকান (অনলাইন বন্ধ — plan.md §১৪.গ): শিপিং/ডেলিভারির বদলে খোলা শিফট আর বাকি
        if (! \App\Support\SalesChannels::online()) {
            $open = \App\Models\PosSession::whereNull('closed_at')->count();

            return [
                ['label' => $prefix.'Bills', 'value' => number_format($orders), 'delta' => self::pct($orders, $prevOrders), 'vs' => $vs, 'tone' => 'pink', 'icon' => 'heroicon-o-receipt-percent'],
                ['label' => $prefix.'Sales', 'value' => '৳ '.self::bdt($sales), 'delta' => self::pct($sales, $prevSales), 'vs' => $vs, 'tone' => 'green', 'icon' => 'heroicon-o-wallet'],
                ['label' => 'Open shifts', 'value' => number_format($open), 'delta' => null, 'vs' => 'right now', 'tone' => 'yellow', 'icon' => 'heroicon-o-calculator'],
                ['label' => 'Due to collect', 'value' => '৳ '.self::bdt(\App\Services\Pos\PosService::totalDue()), 'delta' => null, 'vs' => 'customer dues', 'tone' => 'purple', 'icon' => 'heroicon-o-banknotes'],
                ['label' => 'Total Customers', 'value' => number_format($customers), 'delta' => self::pct($newThisMonth, $newLastMonth), 'vs' => 'this month', 'tone' => 'blue', 'icon' => 'heroicon-o-users'],
            ];
        }

        return [
            ['label' => $prefix.'Orders', 'value' => number_format($orders), 'delta' => self::pct($orders, $prevOrders), 'vs' => $vs, 'tone' => 'pink', 'icon' => 'heroicon-o-shopping-cart'],
            ['label' => $prefix.'Sales', 'value' => '৳ '.self::bdt($sales), 'delta' => self::pct($sales, $prevSales), 'vs' => $vs, 'tone' => 'green', 'icon' => 'heroicon-o-wallet'],
            ['label' => 'To Ship', 'value' => number_format($toShip), 'delta' => self::pct($readyNow, $readyPrev), 'vs' => $vs, 'tone' => 'yellow', 'icon' => 'heroicon-o-truck'],
            ['label' => 'Delivered', 'value' => number_format($del), 'delta' => self::pct($del, $delPrev), 'vs' => $vs, 'tone' => 'purple', 'icon' => 'heroicon-o-check-badge'],
            ['label' => 'Total Customers', 'value' => number_format($customers), 'delta' => self::pct($newThisMonth, $newLastMonth), 'vs' => 'this month', 'tone' => 'blue', 'icon' => 'heroicon-o-users'],
        ];
    }

    /** বাংলাদেশি কমা: 4,85,200 */
    public static function bdt(float $n): string
    {
        $n = (int) round($n);
        $s = (string) abs($n);
        if (strlen($s) > 3) {
            $last3 = substr($s, -3);
            $rest = substr($s, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $s = $rest.','.$last3;
        }

        return ($n < 0 ? '-' : '').$s;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable} */
    public static function period(string $key): array
    {
        $now = CarbonImmutable::now();

        return match ($key) {
            'week' => [$now->startOfWeek(), $now->endOfDay(), $now->startOfWeek()->subWeek(), $now->startOfWeek()->subWeek()->addDays($now->dayOfWeekIso - 1)->endOfDay()],
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth(), $now->subMonthsNoOverflow(2)->startOfMonth(), $now->subMonthsNoOverflow(2)->endOfMonth()],
            'year' => [$now->startOfYear(), $now->endOfDay(), $now->subYearNoOverflow()->startOfYear(), $now->subYearNoOverflow()->endOfDay()],
            // আগের মাসের একই দিন পর্যন্ত — ২৯–৩১ তারিখে আগের মাস ছোট হলে মাসের শেষ দিনেই থামে (এই মাসে ঢোকে না)
            default => [$now->startOfMonth(), $now->endOfDay(), $now->subMonthNoOverflow()->startOfMonth(),
                $now->subMonthNoOverflow()->startOfMonth()->setDay(min($now->day, $now->subMonthNoOverflow()->daysInMonth))->endOfDay()],
        };
    }

    public function salesOverview(string $period): array
    {
        [$f, $t, $pf, $pt] = self::period($period);
        $total = self::sales(Order::query()->whereBetween('created_at', [$f, $t]));
        $prev = self::sales(Order::query()->whereBetween('created_at', [$pf, $pt]));

        $byYear = $period === 'year';
        $rows = Order::query()->whereBetween('created_at', [$f, $t])->whereNotIn('status', self::LOST)
            ->selectRaw(($byYear ? "date_format(created_at, '%Y-%m')" : 'date(created_at)').' as d, sum(total) as s')
            ->groupBy('d')->pluck('s', 'd');
        $points = [];
        for ($d = $f; $d <= $t; $d = $byYear ? $d->addMonth() : $d->addDay()) {
            $k = $byYear ? $d->format('Y-m') : $d->toDateString();
            $points[] = ['label' => $byYear ? $d->format('M') : $d->format('M j'), 'value' => (float) ($rows[$k] ?? 0)];
        }

        return ['total' => $total, 'delta' => self::pct($total, $prev), 'points' => $points, 'label' => self::PERIODS[$period] ?? 'This Month'];
    }

    public function sources(string $period): array
    {
        [$f, $t] = self::period($period);
        $counts = Order::query()->whereBetween('created_at', [$f, $t])->selectRaw('source, count(*) as c')->groupBy('source')->pluck('c', 'source');
        $total = (int) $counts->sum();
        $rows = [];
        foreach (Order::SOURCES as $key => $label) {
            $c = (int) ($counts[$key] ?? 0);
            // POS: শুধু মডিউল চালু থাকলে বা বিক্রি থাকলে
            if (! $c && (($key === Order::SOURCE_POS && ! \App\Support\Modules::enabled('pos')) || ($key === Order::SOURCE_SUBSCRIPTION && ! \App\Services\Order\PreOrders::on()) || ($key === Order::SOURCE_FIELD && ! \App\Support\Modules::enabled('field_sales')) || ($key === Order::SOURCE_STORE && ! \App\Services\Sales\StoreSales::on()))) {
                continue;
            }
            $rows[] = ['key' => $key, 'label' => $key === Order::SOURCE_PHONE ? 'Phone' : ($key === Order::SOURCE_LANDING ? 'Landing Page' : $label),
                'count' => $c, 'pct' => $total ? round($c / $total * 100) : 0, 'color' => (self::SOURCE_COLORS[$key] ?? '#94A3B8') === 'brand' ? \App\Services\Theme\ThemeColors::adminBrand() : (self::SOURCE_COLORS[$key] ?? '#94A3B8')];
        }

        return ['total' => $total, 'rows' => $rows];
    }

    public function todo(): array
    {
        return [
            'pending' => Order::where('status', Order::PENDING)->count(),
            'on_hold' => Order::where('status', Order::ON_HOLD)->count(),
            'ready' => Order::whereIn('status', self::READY)->count(),
            'low' => StockLevels::lowQuery()->count(),
            // কাজ বাকি থাকা রিটার্ন অনুরোধ (নতুন, পার্সেলের অপেক্ষা, রিফান্ড বাকি) — শেষ হওয়াগুলো নয়
            'returns' => \App\Models\ReturnRequest::whereIn('status', \App\Models\ReturnRequest::OPEN)->count(),
        ];
    }

    public function recentOrders(int $limit = 5): Collection
    {
        return Order::query()->latest('created_at')->limit($limit)->with(['latestShipment', 'items.product.mainImage'])->get();
    }

    public function lowStock(int $limit = 3): Collection
    {
        return StockLevels::lowQuery()->with(['mainImage', 'variants:id,product_id,stock'])->get()
            ->sortBy(fn (Product $p) => $p->totalStock())->take($limit)->values();
    }

    /** SVG লাইন চার্ট: পয়েন্ট, Y-অক্ষের দাগ, X লেবেল */
    public static function lineChart(array $points, int $w = 560, int $h = 190): array
    {
        $padL = 46; $padR = 12; $padT = 12; $padB = 30;
        $max = max(1, max(array_column($points, 'value') ?: [0]));
        $step = self::niceStep($max / 4);
        $top = $step * 4;
        $n = max(1, count($points) - 1);
        $xy = [];
        foreach ($points as $i => $p) {
            $xy[] = [$padL + ($w - $padL - $padR) * ($n ? $i / $n : 0), $padT + ($h - $padT - $padB) * (1 - $p['value'] / $top)];
        }
        $path = self::smooth($xy);
        $base = $h - $padB;
        $area = $path.' L'.round(end($xy)[0], 1).','.$base.' L'.round($xy[0][0], 1).','.$base.' Z';
        $ticks = [];
        foreach ([0, 1, 2, 3, 4] as $k) {
            $v = $step * $k;
            $ticks[] = ['y' => $padT + ($h - $padT - $padB) * (1 - $v / $top), 'label' => $v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'K' : (string) (int) $v];
        }
        $labels = [];
        $every = max(1, (int) ceil(count($points) / 6));
        foreach ($points as $i => $p) {
            if ($i % $every === 0 || $i === count($points) - 1 && ($i % $every) > $every / 2) {
                $labels[] = ['x' => $xy[$i][0], 'label' => $p['label']];
            }
        }
        $dots = [];
        foreach ($xy as $i => $pt) {
            if ($i % max(1, (int) ceil(count($xy) / 14)) === 0 || $i === count($xy) - 1) {
                $dots[] = $pt;
            }
        }

        return compact('w', 'h', 'padL', 'padR', 'base', 'path', 'area', 'ticks', 'labels', 'dots');
    }

    private static function niceStep(float $raw): float
    {
        if ($raw <= 0) {
            return 1;
        }
        $mag = 10 ** floor(log10($raw));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($raw <= $m * $mag) {
                return $m * $mag;
            }
        }

        return 10 * $mag;
    }

    /** Catmull-Rom → মসৃণ বক্ররেখা */
    private static function smooth(array $pts): string
    {
        if (count($pts) === 1) {
            return 'M'.round($pts[0][0], 1).','.round($pts[0][1], 1);
        }
        $d = 'M'.round($pts[0][0], 1).','.round($pts[0][1], 1);
        for ($i = 0; $i < count($pts) - 1; $i++) {
            $p0 = $pts[max(0, $i - 1)]; $p1 = $pts[$i]; $p2 = $pts[$i + 1]; $p3 = $pts[min(count($pts) - 1, $i + 2)];
            $c1 = [$p1[0] + ($p2[0] - $p0[0]) / 6, $p1[1] + ($p2[1] - $p0[1]) / 6];
            $c2 = [$p2[0] - ($p3[0] - $p1[0]) / 6, $p2[1] - ($p3[1] - $p1[1]) / 6];
            $d .= sprintf(' C%.1f,%.1f %.1f,%.1f %.1f,%.1f', $c1[0], $c1[1], $c2[0], $c2[1], $p2[0], $p2[1]);
        }

        return $d;
    }

    /** SVG ডোনাট: প্রতি সোর্সের stroke-dasharray */
    public static function donut(array $rows, float $r = 60): array
    {
        $c = 2 * M_PI * $r;
        $total = max(1, array_sum(array_column($rows, 'count')));
        $offset = 0;
        $segs = [];
        foreach ($rows as $row) {
            if ($row['count'] <= 0) {
                continue;
            }
            $len = $row['count'] / $total * $c;
            $segs[] = ['color' => $row['color'], 'dash' => round($len, 2).' '.round($c - $len, 2), 'offset' => round(-$offset, 2)];
            $offset += $len;
        }

        return ['r' => $r, 'segs' => $segs];
    }
}
