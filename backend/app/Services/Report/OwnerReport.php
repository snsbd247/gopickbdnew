<?php

namespace App\Services\Report;

use App\Filament\Pages\StockLevels;
use App\Jobs\SendOwnerReport;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use App\Support\Phone;
use App\Sync\Node;
use Carbon\CarbonImmutable;

/**
 * মালিকের দৈনিক রিপোর্ট (মডিউল owner_report, plan.md §১৪.ট-৩): প্রতিদিন নির্দিষ্ট সময়ে ছোট সারাংশ
 * সর্বোচ্চ ৩টা ফোনে (WhatsApp টেমপ্লেট থাকলে WhatsApp, নইলে SMS) আর ইচ্ছা হলে ইমেইলে। শুধু মূল সাইট, সব শাখার ডেটা।
 */
class OwnerReport
{
    public const MODULE = 'owner_report';

    public const TIME = 'owner_report.time';
    public const PHONES = 'owner_report.phones';
    public const EMAIL = 'owner_report.email';
    public const WA_TEMPLATE = 'owner_report.wa_template';
    public const LAST_SENT = 'owner_report.last_sent';

    public const DEFAULT_TIME = '21:30';

    public const MAX_PHONES = 3;

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! Node::isLocal();
    }

    public function time(): string
    {
        $t = (string) $this->settings->get(self::TIME);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : self::DEFAULT_TIME;
    }

    /** @return array<int, string> ঠিক করা নম্বর, সর্বোচ্চ ৩টা */
    public function phones(): array
    {
        return self::parsePhones((string) $this->settings->get(self::PHONES));
    }

    /** @return array<int, string> */
    public static function parsePhones(?string $raw): array
    {
        $out = [];
        foreach (preg_split('/[,;\n]+/', (string) $raw) ?: [] as $p) {
            if (($n = Phone::normalize($p)) && ! in_array($n, $out, true)) {
                $out[] = $n;
            }
        }

        return array_slice($out, 0, self::MAX_PHONES);
    }

    public function email(): ?string
    {
        $e = trim((string) $this->settings->get(self::EMAIL));

        return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : null;
    }

    /** এখন পাঠানোর সময় হয়েছে আর আজ এখনো যায়নি (ফোন/ইমেইল না দিলে কিছু যায় না — SMS-এর খরচ আছে) */
    public function due(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return static::on() && ($this->phones() || $this->email())
            && $now->format('H:i') >= $this->time()
            && $this->settings->get(self::LAST_SENT) !== $now->toDateString();
    }

    /** @return array{phones: int, email: bool} কতজনকে পাঠানো হলো (queue-তে) */
    public function send(bool $test = false, ?CarbonImmutable $day = null): array
    {
        $day ??= CarbonImmutable::today();
        $phones = $this->phones();
        $email = $this->email();
        if (! $phones && ! $email) {
            return ['phones' => 0, 'email' => false];
        }
        if (! $test) {
            $this->settings->set(self::LAST_SENT, $day->toDateString()); // একই দিনে দুবার নয়
        }
        SendOwnerReport::dispatch($this->text($day), $phones, $email, (string) $this->settings->get(self::WA_TEMPLATE) ?: null);

        return ['phones' => count($phones), 'email' => (bool) $email];
    }

    /** @return array<string, float|int|null> এক দিনের সংখ্যা (বন্ধ মডিউলের ঘর null) */
    public function numbers(CarbonImmutable $day): array
    {
        [$from, $to] = [$day->startOfDay(), $day->endOfDay()];
        $shopSources = [Order::SOURCE_POS, Order::SOURCE_STORE];
        $orders = Order::query()->whereBetween('created_at', [$from, $to])->whereNotIn('status', DashboardData::LOST);
        $shopOn = Modules::enabled('pos') || Modules::enabled('store_sales');

        $n = [
            'sales' => (float) (clone $orders)->sum('total'),
            'orders' => (clone $orders)->count(),
            'online' => (float) (clone $orders)->whereNotIn('source', $shopSources)->sum('total'),
            'online_orders' => (clone $orders)->whereNotIn('source', $shopSources)->count(),
            'shop' => null, 'shop_orders' => null, 'cash_in' => null, 'new_due' => null, 'collected' => null, 'expenses' => null, 'staff' => null, 'absent' => null,
        ];
        if ($shopOn) {
            $shop = (clone $orders)->whereIn('source', $shopSources);
            $n['shop'] = (float) (clone $shop)->sum('total');
            $n['shop_orders'] = (clone $shop)->count();
            $pay = OrderPayment::query()->where('method', '!=', 'advance')->whereBetween('created_at', [$from, $to]);
            $n['cash_in'] = (float) (clone $pay)->sum('amount')
                + (\App\Services\Repair\Repairs::on() ? (float) \App\Models\RepairPayment::query()->whereBetween('created_at', [$from, $to])->sum('amount') : 0); // মেরামতের অগ্রিম নেয়ার দিনে
            $n['collected'] = (float) (clone $pay)->where('is_due_collection', true)->sum('amount');
            $paidNow = (float) OrderPayment::query()->whereIn('order_id', (clone $shop)->select('id'))->where('is_due_collection', false)->sum('amount');
            $n['new_due'] = round(max(0, $n['shop'] - $paidNow), 2);
        }
        if (Modules::enabled('expenses')) {
            $n['expenses'] = (float) Expense::query()->whereDate('expense_date', $day->toDateString())->sum('amount');
        }
        $n['low_stock'] = StockLevels::lowQuery()->count();
        if (Modules::enabled('hrm')) {
            $n['staff'] = Employee::query()->where('status', 'active')->count();
            $came = Attendance::query()->whereDate('date', $day->toDateString())->whereIn('status', ['present', 'late', 'half_day', 'leave', 'holiday'])->count();
            $n['absent'] = max(0, $n['staff'] - $came);
        }

        return $n;
    }

    /** ছোট ইংরেজি লেখা; টাকা "Tk" (৳ দিলে SMS ইউনিকোড হয়, দাম দ্বিগুণ) */
    public function text(CarbonImmutable $day): string
    {
        $n = $this->numbers($day);
        $tk = fn (float $v) => 'Tk '.number_format($v, $v == floor($v) ? 0 : 2);
        $lines = [Brand::name().' - '.$day->format('j M').' report', 'Sales: '.$tk($n['sales']).' ('.$n['orders'].' orders)'];
        if ($n['shop'] !== null && (Modules::enabled('storefront') || $n['online_orders'] > 0)) {
            $lines[] = 'Online: '.$tk($n['online']).' ('.$n['online_orders'].') | Shop: '.$tk($n['shop']).' ('.$n['shop_orders'].')';
        }
        if ($n['cash_in'] !== null) {
            $lines[] = 'Cash in: '.$tk($n['cash_in']);
            $lines[] = 'New due: '.$tk($n['new_due']).' | Collected: '.$tk($n['collected']);
        }
        if ($n['expenses'] !== null) {
            $lines[] = 'Expenses: '.$tk($n['expenses']);
        }
        $lines[] = 'Low stock: '.$n['low_stock'].' products';
        if ($n['absent'] !== null && $n['staff'] > 0) {
            $lines[] = 'Absent staff: '.$n['absent'].' of '.$n['staff'];
        }

        return implode("\n", $lines);
    }
}
