<?php

namespace App\Services\Wallet;

use App\Models\Customer;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ওয়ালেট (ফেজ ১৩)। সব টাকা ঢোকা/বের হওয়া এখান দিয়ে — লেনদেন লেখা + ব্যালেন্স একই DB লেনদেনে।
 * কাস্টমার ওয়ালেট = store credit: কেনাকাটায় খরচ, নগদে তোলা নয়।
 *
 * হিসাব (Accounting চালু থাকলে): ওয়ালেটের টাকা দোকানের দেনা — "Customer wallet (store credit)"।
 *  রিফান্ড → Sales returns (বা Customer advances) / Wallet · checkout-এ খরচ → Wallet / Customer advances
 *  অর্ডার বাতিল → Customer advances / Wallet · ক্যাশব্যাক ও দোকানের ক্রেডিট → Cashback & rewards / Wallet
 */
class WalletService
{
    public function __construct(private ChartOfAccounts $coa) {}

    public static function on(): bool
    {
        return Modules::enabled('wallet');
    }

    public function walletFor(Model $owner): Wallet
    {
        return Wallet::firstOrCreate(['owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->getKey()]);
    }

    /** লগইন করা ইউজারের কাস্টমার রেকর্ড (ওয়ালেট এখানে) */
    public function customerOf(?User $user): ?Customer
    {
        // শুধু অ্যাকাউন্টের OTP-যাচাই করা ফোনের কাস্টমার রেকর্ড (অন্যের নম্বরের রেকর্ড কখনো নয়)
        if (! $user || ! $user->phone || ! $user->phone_verified_at) {
            return null;
        }

        return Customer::where('user_id', $user->id)->where('phone', $user->phone)->orderBy('id')->first();
    }

    public function balanceOf(Model $owner): float
    {
        return (float) (Wallet::where(['owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->getKey()])->value('balance') ?? 0);
    }

    /**
     * লেনদেন: +জমা / −খরচ। খরচে ব্যালেন্সের বেশি নয় (allowNegative ছাড়া)।
     * $counterKey: হিসাবের অন্য দিক (system_key); null হলে হিসাবে এন্ট্রি নেই।
     */
    public function move(Model $owner, float $amount, string $type, ?Model $ref = null, ?string $note = null, ?string $counterKey = null, ?User $by = null, string $liabilityKey = 'wallet_liability', bool $allowNegative = false): WalletTransaction
    {
        $amount = round($amount, 2);
        if ($amount == 0.0) {
            throw new RuntimeException('Amount cannot be zero.');
        }

        return DB::transaction(function () use ($owner, $amount, $type, $ref, $note, $counterKey, $by, $liabilityKey, $allowNegative) {
            $w = $this->walletFor($owner);
            $w = Wallet::lockForUpdate()->findOrFail($w->id);
            $after = round((float) $w->balance + $amount, 2);
            if ($after < 0 && ! ($allowNegative && $amount < 0)) {
                throw new RuntimeException('Not enough wallet balance (has ৳'.number_format((float) $w->balance, 2).').');
            }
            $w->update(['balance' => $after]);
            $tx = WalletTransaction::create([
                'wallet_id' => $w->id, 'amount' => $amount, 'balance_after' => $after, 'type' => $type,
                'reference_type' => $ref?->getMorphClass(), 'reference_id' => $ref?->getKey(),
                'note' => $note ? mb_substr($note, 0, 255) : null, 'created_by' => $by?->id ?? auth()->id(),
            ]);
            if ($counterKey && AutoPoster::on()) {
                $abs = abs($amount);
                $liability = ['account' => $this->coa->get($liabilityKey)];
                $other = ['account' => $this->coa->get($counterKey)];
                // জমা: অন্য দিক ডেবিট, ওয়ালেট (দেনা) ক্রেডিট; খরচ: উল্টো
                $lines = $amount > 0
                    ? [$other + ['debit' => $abs], $liability + ['credit' => $abs]]
                    : [$liability + ['debit' => $abs], $other + ['credit' => $abs]];
                try {
                    app(Ledger::class)->post(now(), $lines, ['type' => 'auto', 'source' => $tx, 'event' => 'wallet.'.$type,
                        'narration' => (WalletTransaction::TYPES[$type] ?? $type).($note ? ' — '.$note : '')]);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return $tx;
        });
    }

    // ---- কাস্টমার ----

    /** checkout: ওয়ালেট থেকে যতটা পারা যায় (অর্ডারের লেনদেনের ভেতরে ডাকা হয়) */
    public function payOrder(Order $o, Customer $c): float
    {
        $use = round(min($this->balanceOf($c), (float) $o->total - (float) $o->advance_paid), 2);
        if ($use <= 0) {
            return 0.0;
        }
        $this->move($c, -$use, 'order_payment', $o, 'Order '.$o->order_no, 'customer_advance');
        $advance = round((float) $o->advance_paid + $use, 2);
        $o->forceFill([
            'wallet_used' => $use, 'wallet_customer_id' => $c->id, 'advance_paid' => $advance,
            'cod_amount' => max(0, round((float) $o->total - $advance, 2)),
            'payment_status' => $advance >= (float) $o->total ? 'paid' : 'partial',
        ])->save();

        return $use;
    }

    /**
     * অর্ডারের ওয়ালেটের মালিক: যার ওয়ালেট থেকে কাটা হয়েছে (orders.wallet_customer_id);
     * পুরনো অর্ডারে (null) আগের মতো অর্ডারের কাস্টমার।
     */
    public function payerOf(Order $o): ?Customer
    {
        return $o->wallet_customer_id ? ($o->walletCustomer ?? $o->customer) : $o->customer;
    }

    /** অর্ডার বাতিল বা ডেলিভারির আগে ফেরত: ওয়ালেটের টাকা ফেরত (যার ওয়ালেট থেকে কাটা হয়েছিল তাকে) */
    public function refundOrderUse(Order $o): void
    {
        $used = round((float) $o->wallet_used, 2);
        $payer = $this->payerOf($o);
        if ($used <= 0 || ! $payer || WalletTransaction::where('type', 'order_refund')->where('reference_type', $o->getMorphClass())->where('reference_id', $o->id)->exists()) {
            return;
        }
        $this->move($payer, $used, 'order_refund', $o, 'Order '.$o->order_no.' '.$o->status, 'customer_advance');
        $advance = max(0, round((float) $o->advance_paid - $used, 2));
        $o->forceFill(['advance_paid' => $advance, 'cod_amount' => max(0, round((float) $o->total - $advance, 2)),
            'payment_status' => $advance > 0 ? 'partial' : 'unpaid'])->save();
    }

    /** রিটার্নের টাকা ওয়ালেটে (ReturnService::complete থেকে) — ওয়ালেটে দেয়া অর্ডারে যে দিয়েছিল তাকে */
    public function creditRefund(ReturnRequest $r, float $amount): void
    {
        $owner = ($r->order?->wallet_customer_id ? $this->payerOf($r->order) : null) ?? $r->customer ?? $r->order?->customer;
        if (! $owner || $amount <= 0) {
            return;
        }
        $this->move($owner, $amount, 'refund', $r, $r->return_no.' — order '.$r->order?->order_no, $r->revenue_recognized ? 'sales_returns' : 'customer_advance');
    }

    public static function cashbackPercent(): float
    {
        return max(0, min(50, (float) app(SettingsRepository::class)->get('general.cashback_percent', 0)));
    }

    /** ডেলিভারির পর ক্যাশব্যাক (সেটিং-এ % থাকলে; শুধু অ্যাকাউন্টওয়ালা কাস্টমার) */
    public function cashbackOnDelivered(Order $o): void
    {
        if ((float) $o->member_discount > 0) {
            return; // মেম্বারের ছাড় পেয়েছে, একই বিলে আবার cashback নয়
        }
        $pct = self::cashbackPercent();
        // আগে দেয়া ক্যাশব্যাক ফেরত নেয়া হলে (ডেলিভারি উল্টানো) আবার ডেলিভারিতে আবার পাবে
        $net = (float) WalletTransaction::whereIn('type', ['cashback', 'cashback_reversal'])->where('reference_type', $o->getMorphClass())->where('reference_id', $o->id)->sum('amount');
        $owner = $this->payerOf($o); // ওয়ালেটে দেয়া অর্ডারে ক্রেতা নিজে, নইলে অর্ডারের কাস্টমার
        if ($pct <= 0 || ! $owner?->user_id || $net > 0.009) {
            return;
        }
        $amount = round(max(0, (float) $o->subtotal - (float) $o->discount) * $pct / 100, 2);
        if ($amount > 0) {
            $this->move($owner, $amount, 'cashback', $o, $pct.'% on order '.$o->order_no, 'cashback');
        }
    }

    /** ডেলিভারির পর পুরো রিটার্ন: ক্যাশব্যাক ফেরত নেয়া (ব্যালেন্সে যতটা আছে) */
    public function reverseCashback(Order $o): void
    {
        $given = (float) WalletTransaction::where('type', 'cashback')->where('reference_type', $o->getMorphClass())->where('reference_id', $o->id)->sum('amount');
        $taken = (float) -WalletTransaction::where('type', 'cashback_reversal')->where('reference_type', $o->getMorphClass())->where('reference_id', $o->id)->sum('amount');
        $owner = $this->payerOf($o); // ক্যাশব্যাক যে পেয়েছিল
        $amount = round(min($given - $taken, $owner ? $this->balanceOf($owner) : 0), 2);
        if ($amount > 0) {
            $this->move($owner, -$amount, 'cashback_reversal', $o, 'Order '.$o->order_no.' returned', 'cashback');
        }
    }

    // ---- লয়্যালটি পয়েন্ট (পুরনো সাইট থেকে আনা) ----

    /** ১ পয়েন্টে কত টাকা (সেটিং); 0 = রূপান্তর বন্ধ */
    public static function pointsRate(): float
    {
        return max(0, (float) app(SettingsRepository::class)->get('general.points_taka_per_point', 0));
    }

    /** একবারে সর্বনিম্ন কত পয়েন্ট রূপান্তর করা যায় (সেটিং) */
    public static function pointsMin(): int
    {
        return max(1, (int) app(SettingsRepository::class)->get('general.points_min_convert', 1));
    }

    /** কাস্টমার নিজে পয়েন্ট → ওয়ালেটের টাকা। হিসাবে Cashback & rewards খরচ। */
    public function convertPoints(Customer $c, int $points): WalletTransaction
    {
        $rate = self::pointsRate();
        if (! self::on() || $rate <= 0) {
            throw new RuntimeException('Points cannot be converted right now.');
        }
        $min = self::pointsMin();
        if ($points < $min) {
            throw new RuntimeException("Convert at least {$min} points.");
        }

        return DB::transaction(function () use ($c, $points, $rate) {
            $row = Customer::lockForUpdate()->findOrFail($c->id);
            if ($points > (int) $row->loyalty_points) {
                throw new RuntimeException('You have only '.(int) $row->loyalty_points.' points.');
            }
            $amount = round($points * $rate, 2);
            if ($amount <= 0) {
                throw new RuntimeException('Points cannot be converted right now.');
            }
            $row->forceFill(['loyalty_points' => (int) $row->loyalty_points - $points])->save();

            return $this->move($row, $amount, 'points_conversion', null, $points.' points', 'cashback');
        });
    }

    /** অ্যাডমিনের হাতে জমা/কাটা (goodwill, ভুল ঠিক করা) */
    public function adjust(Model $owner, float $amount, string $note, ?User $by = null): WalletTransaction
    {
        if (trim($note) === '') {
            throw new RuntimeException('Write a reason.');
        }

        return $this->move($owner, $amount, $amount > 0 ? 'admin_credit' : 'admin_debit', null, $note, 'cashback', $by);
    }
}
