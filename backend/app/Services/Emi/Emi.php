<?php

namespace App\Services\Emi;

use App\Jobs\SendShopSms;
use App\Models\EmiFine;
use App\Models\EmiPlan;
use App\Models\Order;
use App\Models\User;
use App\Services\Due\DueBook;
use App\Services\Payments\CustomerPayments;
use App\Services\Report\DashboardData;
use App\Services\Sales\ServiceBill;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * কিস্তিতে বিক্রি (মডিউল emi, plan.md §১৪.ঠ-১৪)। Due book-এর ওপর বসে:
 * বিক্রি হয় সাধারণ নিয়মে (ডাউন পেমেন্ট = বিলে যা দেয়া হয়েছে), বাকিটা মাসিক কিস্তি।
 * কিস্তির টাকা ওই বিলেই জমা পড়ে, তাই লেজার, রসিদ, Due book সব মেলে। জরিমানা আলাদা ছোট বিল (Service income)।
 */
class Emi
{
    public const LATE_FEE = 'emi.late_fee';
    public const GRACE = 'emi.grace_days';
    public const REMIND = 'emi.remind';           // কিস্তির আগে SMS (ডিফল্ট বন্ধ)
    public const REMIND_DAYS = 'emi.remind_days';
    public const TERMS = 'emi.terms';

    public const MAX_MONTHS = 36;

    public function __construct(private SettingsRepository $settings, private DueBook $book) {}

    public static function on(): bool
    {
        return Modules::enabled('emi') && DueBook::on();
    }

    /**
     * @param  array{months:mixed, first:string, late_fee?:mixed, grace_days?:mixed, customer_nid?:?string, guarantor_name?:?string, guarantor_phone?:?string, guarantor_relation?:?string,
     *               guarantor_address?:?string, guarantor_nid?:?string, photos?:array, note?:?string}  $d
     */
    public function create(Order $o, array $d, User $by): EmiPlan
    {
        if (\App\Sync\Node::isLocal()) {
            throw new RuntimeException('EMI is made on the main site.');
        }
        $months = (int) $d['months'];
        if ($months < 2 || $months > self::MAX_MONTHS) {
            throw new RuntimeException('Choose 2 to '.self::MAX_MONTHS.' months.');
        }

        return DB::transaction(function () use ($o, $d, $by, $months) {
            $o = Order::lockForUpdate()->findOrFail($o->id);
            if (EmiPlan::where('order_id', $o->id)->exists()) {
                throw new RuntimeException('This bill is already on EMI.');
            }
            if (! $o->customer_id || $o->phone === \App\Services\Pos\PosService::WALK_IN_PHONE) {
                throw new RuntimeException('EMI needs a customer with a mobile number.');
            }
            $due = $o->posDue();
            $this->book->makePlan($o, $months, (string) $d['first'], 30, $by, emi: true);
            $clean = collect(['customer_nid', 'guarantor_name', 'guarantor_phone', 'guarantor_relation', 'guarantor_address', 'guarantor_nid', 'note'])->mapWithKeys(fn ($k) => [$k => filled($d[$k] ?? null) ? trim((string) $d[$k]) : null])->all();

            return EmiPlan::create($clean + ['plan_no' => EmiPlan::nextNumber(), 'order_id' => $o->id, 'customer_id' => $o->customer_id, 'down_payment' => max(0, round((float) $o->total - $due, 2)), 'financed' => $due, 'months' => $months,
                'photos' => array_values($d['photos'] ?? []) ?: null, 'late_fee' => max(0, round((float) ($d['late_fee'] ?? 0), 2)), 'grace_days' => max(0, min(60, (int) ($d['grace_days'] ?? 0))), 'created_by' => $by->id]);
        });
    }

    /** @return array{rows: array, due: float, overdue: float, late: int, next: ?array, state: string} */
    public function status(EmiPlan $p): array
    {
        $o = $p->order;
        $live = $o && $o->status === Order::DELIVERED;
        $rows = $live ? DueBook::plan($o) : [];
        $due = $live ? $o->posDue() : 0.0;
        $late = array_filter($rows, fn ($r) => $r['state'] === 'overdue');
        $next = collect($rows)->first(fn ($r) => $r['state'] !== 'paid');

        return ['rows' => $rows, 'due' => $due, 'overdue' => round(array_sum(array_column($late, 'left')), 2), 'late' => count($late), 'next' => $next,
            'state' => ! $live ? 'cancelled' : ($due <= 0.009 ? 'paid' : ($late ? 'late' : 'running'))];
    }

    public const STATES = ['running' => ['Running', 'blue'], 'late' => ['Late', 'red'], 'paid' => ['Paid', 'green'], 'cancelled' => ['Bill cancelled', 'gray']];

    /** কিস্তির টাকা ওই বিলে */
    public function pay(EmiPlan $p, float $amount, string $method, ?string $reference, User $by): \App\Models\OrderPayment
    {
        $pay = app(CustomerPayments::class)->receiveOnInvoice($p->order, $amount, $method, $reference, $p->plan_no, $by);
        $this->close($p);

        return $pay;
    }

    private function close(EmiPlan $p): void
    {
        $paid = $this->status($p->setRelation('order', $p->order()->first()))['state'] === 'paid';
        if ($paid !== ($p->closed_at !== null)) {
            $p->update(['closed_at' => $paid ? now() : null]);
        }
    }

    public function collectFine(EmiFine $f, string $method, ?string $reference, User $by): EmiFine
    {
        return DB::transaction(function () use ($f, $method, $reference, $by) {
            $f = EmiFine::with('plan.customer', 'plan.order')->lockForUpdate()->findOrFail($f->id);
            $this->open($f);
            $bill = app(ServiceBill::class)->make('late_fee', $f->plan->customer, [['name' => 'Late fee — '.$f->plan->plan_no.', instalment '.$f->seq, 'amount' => $f->amount]],
                ['paid' => $f->amount + $this->vatOn($f->amount), 'method' => $method, 'reference' => $reference, 'warehouse_id' => $f->plan->order?->warehouse_id], $by);
            $f->update(['status' => 'paid', 'order_id' => $bill->id, 'settled_by' => $by->id, 'settled_at' => now()]);

            return $f;
        });
    }

    private function vatOn(float $amount): float
    {
        [$vat, $incl] = app(\App\Services\Accounting\Vat::class)->on($amount);

        return $incl ? 0.0 : (float) $vat;
    }

    public function waiveFine(EmiFine $f, User $by): void
    {
        $this->open($f);
        $f->update(['status' => 'waived', 'settled_by' => $by->id, 'settled_at' => now()]);
    }

    private function open(EmiFine $f): void
    {
        if ($f->status !== 'due') {
            throw new RuntimeException('This fine is already settled.');
        }
    }

    /** চুক্তি তুলে নেয়া: কিস্তি মুছে যায়, বিলের বাকি যেমন ছিল থাকে */
    public function cancel(EmiPlan $p): void
    {
        if ($p->fines()->where('status', 'paid')->exists()) {
            throw new RuntimeException('A fine was already taken on this EMI, so it cannot be removed.');
        }
        DB::transaction(function () use ($p) {
            \App\Models\DueInstalment::where('order_id', $p->order_id)->get()->each->delete();
            $p->fines()->get()->each->delete();
            $p->delete();
        });
        foreach ($p->photos ?? [] as $f) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($f);
        }
    }

    /** @return array{fines:int, sms:int} রোজ: জরিমানা বসানো, কিস্তির আগের SMS, শোধ হওয়াগুলো বন্ধ */
    public function daily(): array
    {
        $n = ['fines' => 0, 'sms' => 0];
        if (! self::on() || ! DueBook::canSend()) {
            return $n;
        }
        $remind = (string) $this->settings->get(self::REMIND) === '1';
        $days = max(1, min(15, (int) $this->settings->get(self::REMIND_DAYS, 3)));
        EmiPlan::whereNull('closed_at')->with('order.dueInstalments', 'customer')->chunkById(200, function ($list) use (&$n, $remind, $days) {
            foreach ($list as $p) {
                $s = $this->status($p);
                if ($s['state'] === 'paid') {
                    $p->update(['closed_at' => now()]);
                }
                if (in_array($s['state'], ['paid', 'cancelled'], true)) {
                    continue;
                }
                foreach ($s['rows'] as $r) {
                    $i = $r['i'];
                    if ($r['state'] === 'overdue' && $p->late_fee > 0 && $i->due_date->copy()->addDays($p->grace_days)->lt(today())) {
                        $n['fines'] += (int) EmiFine::firstOrCreate(['emi_plan_id' => $p->id, 'seq' => $i->seq], ['amount' => $p->late_fee])->wasRecentlyCreated;
                    }
                    if ($remind && in_array($r['state'], ['upcoming', 'partial'], true) && $i->due_date->lte(today()->addDays($days)) && $i->due_date->gt(today()) && ! ($p->reminded_for && $p->reminded_for->gte($i->due_date))
                        && $p->customer && ! $p->customer->is_blocked) {
                        $p->update(['reminded_for' => $i->due_date->toDateString()]);
                        SendShopSms::dispatch($p->customer->phone, $this->message($i->due_date, $r['left']), 'emi');
                        $n['sms']++;
                    }
                }
            }
        });

        return $n;
    }

    public function message(Carbon $date, float $left): string
    {
        $phone = $this->settings->get('general.phone');

        return Brand::name().': your instalment of Tk '.DashboardData::bdt($left).' is due on '.$date->format('j M Y').'.'.($phone ? ' Call '.$phone.'.' : '').' Thank you.';
    }
}
