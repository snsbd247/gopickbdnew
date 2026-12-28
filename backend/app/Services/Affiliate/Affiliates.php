<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate;
use App\Models\AffiliatePayout;
use App\Models\AffiliateReferral;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Settings\SettingsRepository;
use App\Services\Wallet\WalletService;
use App\Support\Modules;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Affiliate / Reseller (মডিউল `affiliate`, plan.md §১৪.ট-১, v1.44.0)।
 *
 * - লিংক `?ref=CODE` → ওয়েবসাইট মনে রাখে (cookie_days), অর্ডারের সাথে `ref` আসে → attach()।
 * - কমিশন = (subtotal − ছাড়) × % — লাইন ধরে: affiliate-এর নিজের % → ক্যাটাগরির % → ডিফল্ট %। ডেলিভারি চার্জে নয়।
 * - নিজের ফোন/অ্যাকাউন্টে নিজের লিংকে অর্ডার = কমিশন নয়। শুধু Website আর Landing page-এর অর্ডার।
 * - Delivered → earned; hold_days পরে release() → available (তখনই হিসাব: Affiliate commission খরচ ↔ Affiliate commission payable)।
 *   available হওয়ার আগে বাতিল/ফেরত → cancelled (হিসাবে কিছু বসেনি)। available-এর পরে ফেরত হলে কমিশন থাকে।
 * - তোলা: balance = available − (requested + paid payouts)। দেয়া: payable ↔ Cash/bKash/Nagad/Bank, বা Wallet (store credit)।
 * - শুধু মূল সাইটে (শাখার PC-তে বন্ধ)।
 */
class Affiliates
{
    public const MODULE = 'affiliate';

    public const RATE = 'affiliate.rate';
    public const COOKIE_DAYS = 'affiliate.cookie_days';
    public const HOLD_DAYS = 'affiliate.hold_days';
    public const MIN_PAYOUT = 'affiliate.min_payout';
    public const AUTO_APPROVE = 'affiliate.auto_approve';

    /** কোডের অক্ষর: ভুল পড়ার মতো 0/O/1/I/L বাদ */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const SOURCES = [Order::SOURCE_WEBSITE, Order::SOURCE_LANDING];

    public function __construct(private SettingsRepository $settings, private ChartOfAccounts $coa) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! \App\Sync\Node::isLocal();
    }

    private static function num(string $key, float $default): float
    {
        $v = app(SettingsRepository::class)->get($key);

        return is_numeric($v) ? (float) $v : $default;
    }

    public static function defaultRate(): float
    {
        return max(0, min(50, self::num(self::RATE, 5)));
    }

    public static function cookieDays(): int
    {
        return (int) max(1, min(365, self::num(self::COOKIE_DAYS, 30)));
    }

    public static function holdDays(): int
    {
        return (int) max(0, min(90, self::num(self::HOLD_DAYS, 7)));
    }

    public static function minPayout(): float
    {
        return max(0, self::num(self::MIN_PAYOUT, 500));
    }

    public static function autoApprove(): bool
    {
        return app(SettingsRepository::class)->get(self::AUTO_APPROVE) === '1';
    }

    public static function normalize(?string $code): string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $code) ?? '');
    }

    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Affiliate::where('code', $code)->exists());

        return $code;
    }

    // ---------------------------------------------------------------- অ্যাকাউন্ট

    /** কাস্টমারের আবেদন (অ্যাকাউন্ট থেকে) */
    public function apply(Customer $c, string $method, string $account, ?string $note = null): Affiliate
    {
        if (! isset(Affiliate::PAYOUT_METHODS[$method])) {
            throw new RuntimeException('Choose how you want to get paid.');
        }
        $a = Affiliate::where('customer_id', $c->id)->first();
        if ($a && $a->status !== Affiliate::REJECTED) {
            throw new RuntimeException($a->status === Affiliate::APPROVED ? 'You are already an affiliate.' : 'Your application is already being checked.');
        }
        if ($a) {
            throw new RuntimeException('Your earlier application was not approved. Please contact us.');
        }
        $auto = self::autoApprove();

        return Affiliate::create([
            'customer_id' => $c->id, 'code' => $this->newCode(), 'status' => $auto ? Affiliate::APPROVED : Affiliate::PENDING,
            'payout_method' => $method, 'payout_account' => mb_substr(trim($account), 0, 150),
            'note' => $note ? mb_substr(trim($note), 0, 255) : null, 'applied_at' => now(), 'approved_at' => $auto ? now() : null,
        ]);
    }

    /** স্টাফ যোগ করেন (ফোন দিয়ে; কাস্টমার না থাকলে তৈরি) — সাথে সাথে Active */
    public function add(string $phone, string $name, ?float $rate, ?string $method, ?string $account, ?User $by): Affiliate
    {
        $p = Phone::normalize($phone);
        if (! $p) {
            throw new RuntimeException('Enter a valid mobile number.');
        }
        $c = Customer::firstOrCreate(['phone' => $p], ['name' => trim($name) !== '' ? trim($name) : $p]);
        if (Affiliate::where('customer_id', $c->id)->exists()) {
            throw new RuntimeException('This customer is already in the affiliate list.');
        }

        return Affiliate::create([
            'customer_id' => $c->id, 'code' => $this->newCode(), 'status' => Affiliate::APPROVED, 'rate' => $rate,
            'payout_method' => isset(Affiliate::PAYOUT_METHODS[$method]) ? $method : null,
            'payout_account' => $account ? mb_substr(trim($account), 0, 150) : null,
            'applied_at' => now(), 'approved_at' => now(), 'approved_by' => $by?->id,
        ]);
    }

    public function approve(Affiliate $a, ?float $rate, ?User $by): void
    {
        $a->update(['status' => Affiliate::APPROVED, 'rate' => $rate, 'approved_at' => $a->approved_at ?? now(), 'approved_by' => $by?->id]);
    }

    public function setStatus(Affiliate $a, string $status): void
    {
        if (! isset(Affiliate::STATUSES[$status])) {
            throw new RuntimeException('Unknown status.');
        }
        $a->update(['status' => $status]);
    }

    /** লিংকে ক্লিক (ওয়েবসাইট প্রতি সেশনে একবার পাঠায়) */
    public function click(?string $code): bool
    {
        $n = self::normalize($code);

        return $n !== '' && Affiliate::where('code', $n)->where('status', Affiliate::APPROVED)->increment('clicks') > 0;
    }

    // ---------------------------------------------------------------- অর্ডার

    /**
     * নতুন অর্ডারে affiliate বসানো। $refAt = ওয়েবসাইট কবে লিংক মনে রেখেছিল (unix)।
     * ফেরত: কমিশনের সারি, না হলে null (কারণ চুপচাপ — কাস্টমারের অর্ডার কখনো আটকায় না)।
     */
    public function attach(Order $o, ?string $code, ?int $refAt = null): ?AffiliateReferral
    {
        $n = self::normalize($code);
        if (! static::on() || $n === '' || ! in_array($o->source, self::SOURCES, true)) {
            return null;
        }
        if ($refAt && $refAt < now()->subDays(self::cookieDays())->timestamp) {
            return null; // লিংকের মেয়াদ পার
        }
        $a = Affiliate::with('customer')->where('code', $n)->where('status', Affiliate::APPROVED)->first();
        if (! $a || ! $a->customer) {
            return null;
        }
        // নিজের লিংকে নিজের অর্ডার নয়
        if ($a->customer->phone === $o->phone || ($a->customer->user_id && $a->customer->user_id === $o->user_id) || $a->customer_id === $o->customer_id) {
            return null;
        }
        [$base, $amount] = $this->commission($o, $a);
        if ($amount <= 0) {
            return null;
        }
        $o->forceFill(['affiliate_id' => $a->id])->save();

        return AffiliateReferral::create(['affiliate_id' => $a->id, 'order_id' => $o->id, 'base_amount' => $base, 'amount' => $amount, 'status' => AffiliateReferral::PENDING]);
    }

    /** @return array{0: float, 1: float} [কমিশনের ভিত্তি, কমিশন] */
    public function commission(Order $o, Affiliate $a): array
    {
        $subtotal = (float) $o->subtotal;
        $base = round(max(0, $subtotal - (float) $o->discount), 2);
        if ($subtotal <= 0 || $base <= 0) {
            return [0.0, 0.0];
        }
        $share = $base / $subtotal; // ছাড় লাইনগুলোর দামের অনুপাতে
        $items = $o->relationLoaded('items') ? $o->items : $o->items()->get();
        $cats = Product::withTrashed()->whereIn('id', $items->pluck('product_id')->filter())->pluck('category_id', 'id');
        $catRates = Category::whereIn('id', $cats->filter()->unique())->pluck('affiliate_rate', 'id');
        $amount = 0.0;
        foreach ($items as $it) {
            $rate = $a->rate !== null ? (float) $a->rate
                : (($r = $catRates[$cats[$it->product_id] ?? 0] ?? null) !== null ? (float) $r : self::defaultRate());
            $amount += (float) $it->line_total * $share * $rate / 100;
        }

        return [$base, round($amount, 2)];
    }

    /** অর্ডারের স্ট্যাটাস বদলালে (OrderStatusService) */
    public function onStatus(Order $o, string $to): void
    {
        $r = AffiliateReferral::where('order_id', $o->id)->first();
        if (! $r) {
            return;
        }
        if (in_array($to, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true) && $r->status === AffiliateReferral::PENDING) {
            // অর্ডারের পণ্য/ছাড় পরে বদলে থাকলে কমিশনও সেই অনুপাতে; রেট অর্ডারের সময়েরটাই (পরে রেট বদলালে আগের অর্ডার বদলায় না)
            $base = round(max(0, (float) $o->subtotal - (float) $o->discount), 2);
            $amount = (float) $r->base_amount > 0 ? round((float) $r->amount * $base / (float) $r->base_amount, 2) : (float) $r->amount;
            $r->update(['base_amount' => $base, 'amount' => $amount, 'status' => $amount > 0 ? AffiliateReferral::EARNED : AffiliateReferral::CANCELLED, 'earned_at' => $amount > 0 ? now() : null]);
        } elseif (in_array($to, [Order::CANCELLED, Order::RETURNED], true) && in_array($r->status, [AffiliateReferral::PENDING, AffiliateReferral::EARNED], true)) {
            $r->update(['status' => AffiliateReferral::CANCELLED]);
        }
    }

    /** ভুল ডেলিভারি উল্টালে: earned → pending (available হয়ে গেলে থাকে) */
    public function onUndoDelivery(Order $o): void
    {
        AffiliateReferral::where('order_id', $o->id)->where('status', AffiliateReferral::EARNED)
            ->update(['status' => AffiliateReferral::PENDING, 'earned_at' => null]);
    }

    /** ফেরতের সময় পার হওয়া কমিশন → available + হিসাব (দৈনিক `affiliate:release`) */
    public function release(): int
    {
        $n = 0;
        AffiliateReferral::where('status', AffiliateReferral::EARNED)->where('earned_at', '<=', now()->subDays(self::holdDays()))
            ->orderBy('id')->each(function (AffiliateReferral $r) use (&$n) {
                DB::transaction(function () use ($r, &$n) {
                    $r = AffiliateReferral::lockForUpdate()->find($r->id);
                    if (! $r || $r->status !== AffiliateReferral::EARNED) {
                        return;
                    }
                    // এর মধ্যে আংশিক মাল ফেরত এলে তার অংশের কমিশন বাদ
                    $o = $r->order()->withoutGlobalScope('branch')->first();
                    $back = $o ? \App\Models\ReturnRequest::with('items')->where('order_id', $o->id)->whereIn('status', ['received', 'completed'])->get()->sum(fn ($x) => $x->itemsValue()) : 0;
                    if ($back > 0 && (float) $o->subtotal > 0) {
                        $keep = max(0, 1 - $back / (float) $o->subtotal);
                        $r->fill(['base_amount' => round((float) $r->base_amount * $keep, 2), 'amount' => round((float) $r->amount * $keep, 2)]);
                    }
                    if ((float) $r->amount <= 0) {
                        $r->fill(['status' => AffiliateReferral::CANCELLED])->save();

                        return;
                    }
                    $r->fill(['status' => AffiliateReferral::AVAILABLE, 'available_at' => now()])->save();
                    $n++;
                    if (AutoPoster::on()) {
                        app(Ledger::class)->post(now(), [
                            ['account' => $this->coa->get('affiliate_commission'), 'debit' => (float) $r->amount],
                            ['account' => $this->coa->get('affiliate_payable'), 'credit' => (float) $r->amount],
                        ], ['type' => 'auto', 'source' => $r, 'event' => 'affiliate.commission',
                            'narration' => 'Affiliate commission — order '.($r->order?->order_no ?? '#'.$r->order_id)]);
                    }
                });
            });

        return $n;
    }

    // ---------------------------------------------------------------- টাকা

    /** @return array{clicks: int, orders: int, pending: float, earned: float, available: float, paid: float, requested: float, balance: float} */
    public function stats(Affiliate $a): array
    {
        $sum = fn (string $s) => round((float) $a->referrals()->where('status', $s)->sum('amount'), 2);
        $paid = round((float) $a->payouts()->where('status', AffiliatePayout::PAID)->sum('amount'), 2);
        $req = round((float) $a->payouts()->where('status', AffiliatePayout::REQUESTED)->sum('amount'), 2);
        $available = $sum(AffiliateReferral::AVAILABLE);

        return [
            'clicks' => (int) $a->clicks,
            'orders' => $a->referrals()->where('status', '!=', AffiliateReferral::CANCELLED)->count(),
            'pending' => $sum(AffiliateReferral::PENDING), 'earned' => $sum(AffiliateReferral::EARNED),
            'available' => $available, 'paid' => $paid, 'requested' => $req,
            'balance' => round(max(0, $available - $paid - $req), 2),
        ];
    }

    public function balance(Affiliate $a): float
    {
        return $this->stats($a)['balance'];
    }

    /** affiliate-এর অনুরোধ (একসাথে একটাই খোলা) */
    public function requestPayout(Affiliate $a, float $amount): AffiliatePayout
    {
        $amount = round($amount, 2);
        if ($a->status !== Affiliate::APPROVED) {
            throw new RuntimeException('Your affiliate account is not active.');
        }
        if (! $a->payout_method || ! $a->payout_account) {
            throw new RuntimeException('Add your bKash / Nagad / bank account first.');
        }

        return DB::transaction(function () use ($a, $amount) {
            Affiliate::lockForUpdate()->find($a->id);
            if ($a->payouts()->where('status', AffiliatePayout::REQUESTED)->exists()) {
                throw new RuntimeException('You already have a request waiting.');
            }
            $min = self::minPayout();
            if ($amount < max(1, $min)) {
                throw new RuntimeException('The minimum is ৳'.number_format($min).'.');
            }
            if ($amount > $this->balance($a)) {
                throw new RuntimeException('You can withdraw up to ৳'.number_format($this->balance($a), 2).'.');
            }

            return AffiliatePayout::create(['affiliate_id' => $a->id, 'amount' => $amount, 'method' => $a->payout_method,
                'account_no' => $a->payout_account, 'status' => AffiliatePayout::REQUESTED]);
        });
    }

    /** অনুরোধ ছাড়াই স্টাফ টাকা দেন */
    public function payNow(Affiliate $a, float $amount, string $method, ?string $reference, ?User $by): AffiliatePayout
    {
        $amount = round($amount, 2);

        return DB::transaction(function () use ($a, $amount, $method, $reference, $by) {
            Affiliate::lockForUpdate()->find($a->id); // একসাথে দুবার চাপলে ব্যালেন্সের বেশি যেন না যায়
            if ($amount <= 0 || $amount > $this->balance($a)) {
                throw new RuntimeException('You can pay up to ৳'.number_format($this->balance($a), 2).'.');
            }
            $p = AffiliatePayout::create(['affiliate_id' => $a->id, 'amount' => $amount, 'method' => $method,
                'account_no' => $method === $a->payout_method ? $a->payout_account : null, 'status' => AffiliatePayout::REQUESTED]);

            return $this->pay($p, $method, $reference, $by);
        });
    }

    /** টাকা দেয়া (হিসাবসহ) */
    public function pay(AffiliatePayout $p, string $method, ?string $reference, ?User $by): AffiliatePayout
    {
        if (! isset(AffiliatePayout::METHODS[$method])) {
            throw new RuntimeException('Choose how you paid.');
        }

        return DB::transaction(function () use ($p, $method, $reference, $by) {
            $p = AffiliatePayout::with('affiliate.customer')->lockForUpdate()->findOrFail($p->id);
            if ($p->status !== AffiliatePayout::REQUESTED) {
                throw new RuntimeException('This payout is already '.strtolower(AffiliatePayout::STATUSES[$p->status] ?? $p->status).'.');
            }
            $amount = (float) $p->amount;
            $p->update(['status' => AffiliatePayout::PAID, 'method' => $method, 'reference' => $reference ? mb_substr(trim($reference), 0, 100) : null,
                'paid_at' => now(), 'paid_by' => $by?->id]);
            if ($method === 'wallet') {
                // Wallet: payable ডেবিট, wallet দেনা ক্রেডিট (WalletService নিজেই এন্ট্রি দেয়)
                app(WalletService::class)->move($p->affiliate->customer, $amount, 'affiliate', $p, 'Affiliate commission', 'affiliate_payable', $by);
            } elseif (AutoPoster::on()) {
                app(Ledger::class)->post(now(), [
                    ['account' => $this->coa->get('affiliate_payable'), 'debit' => $amount],
                    ['account' => $this->coa->forMethod($method), 'credit' => $amount],
                ], ['type' => 'auto', 'source' => $p, 'event' => 'affiliate.paid',
                    'narration' => 'Affiliate payout — '.($p->affiliate->customer->name ?? $p->affiliate->code).($p->reference ? ' ('.$p->reference.')' : '')]);
            }

            return $p;
        });
    }

    public function rejectPayout(AffiliatePayout $p, ?string $note): void
    {
        if ($p->status !== AffiliatePayout::REQUESTED) {
            throw new RuntimeException('Only a waiting request can be rejected.');
        }
        $p->update(['status' => AffiliatePayout::REJECTED, 'note' => $note ? mb_substr(trim($note), 0, 255) : null]);
    }
}
