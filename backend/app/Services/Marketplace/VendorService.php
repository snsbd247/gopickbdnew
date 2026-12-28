<?php

namespace App\Services\Marketplace;

use App\Models\Account;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEarning;
use App\Models\VendorPayout;
use App\Models\WalletTransaction;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Settings\SettingsRepository;
use App\Services\Wallet\WalletService;
use App\Support\Modules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * মাল্টি-ভেন্ডর (ফেজ ১৫)। ডেলিভারি প্ল্যাটফর্ম করে, COD প্ল্যাটফর্মে আসে; ভেন্ডরের ভাগ = বিক্রি − কমিশন।
 *
 * ধাপ: ডেলিভারি → আয়ের লাইন (pending) → হোল্ডের দিন পার হলে সেটেলমেন্ট → ভেন্ডর ওয়ালেট → টাকা তোলার অনুরোধ → প্ল্যাটফর্ম পাঠায়।
 * ডেলিভারির পর রিটার্ন → উল্টো লাইন (−), পরের সেটেলমেন্টে কাটা যায়।
 *
 * হিসাব (Accounting চালু থাকলে): বিক্রি নিজে AutoPoster-এ পুরো দামে Sales; ভেন্ডরের মালের কেনা দাম ০।
 *  আয়ের লাইন → Vendors' share of sales / Vendor payable · রিটার্ন → উল্টো · Payout → Vendor payable / ক্যাশ-বিকাশ-ব্যাংক।
 *  তাই লাভ-ক্ষতিতে প্ল্যাটফর্মের কমিশন = Sales − Vendors' share। ভেন্ডর ওয়ালেট = Vendor payable-এর সেটেল হওয়া অংশ।
 */
class VendorService
{
    public const SETTLE_DAYS = 'marketplace.settle_after_days';
    public const MIN_PAYOUT = 'marketplace.min_payout';
    public const REGISTRATION = 'marketplace.registration_open';

    public function __construct(private CommissionService $commission, private WalletService $wallet, private ChartOfAccounts $coa, private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled('multivendor');
    }

    public function settleDays(): int
    {
        return max(0, min(90, (int) $this->settings->get(self::SETTLE_DAYS, 7)));
    }

    public function minPayout(): float
    {
        return max(0, (float) $this->settings->get(self::MIN_PAYOUT, 0));
    }

    public function registrationOpen(): bool
    {
        return self::on() && (string) $this->settings->get(self::REGISTRATION, '1') !== '0';
    }

    // ---- ভেন্ডর ----

    /** নতুন ভেন্ডর (রেজিস্ট্রেশন পেজ বা অ্যাডমিন) — অনুমোদনের অপেক্ষায় */
    public function register(array $d, bool $approved = false, ?User $by = null): Vendor
    {
        return DB::transaction(function () use ($d, $approved, $by) {
            $email = mb_strtolower(trim((string) $d['email']));
            if (User::where('email', $email)->exists()) {
                throw new RuntimeException('An account with this email already exists.');
            }
            if (! empty($d['phone']) && User::where('phone', $d['phone'])->exists()) {
                throw new RuntimeException('An account with this phone number already exists.');
            }
            $user = User::create([
                'name' => $d['name'] ?? $d['shop_name'], 'email' => $email, 'phone' => $d['phone'] ?? null,
                'password' => $d['password'], 'type' => User::TYPE_VENDOR,
            ]);
            $v = Vendor::create([
                'user_id' => $user->id, 'shop_name' => $d['shop_name'], 'slug' => Vendor::uniqueSlug($d['shop_name']),
                'phone' => $d['phone'] ?? null, 'email' => $email, 'address' => $d['address'] ?? null,
                'nid' => $d['nid'] ?? null, 'trade_license' => $d['trade_license'] ?? null,
                'payout_method' => $d['payout_method'] ?? null, 'payout_account' => $d['payout_account'] ?? null,
                'status' => 'pending',
            ]);

            return $approved ? $this->setStatus($v, 'approved', null, $by) : $v;
        });
    }

    public function setStatus(Vendor $v, string $status, ?string $note = null, ?User $by = null): Vendor
    {
        if (! array_key_exists($status, Vendor::STATUSES)) {
            throw new RuntimeException('Unknown status.');
        }
        $v->status = $status;
        if ($note !== null && trim($note) !== '') {
            $v->admin_note = $note;
        }
        if ($status === 'approved' && ! $v->approved_at) {
            $v->approved_at = now();
            $v->approved_by = $by?->id ?? auth()->id();
        }
        $v->save();
        $v->user?->forceFill(['is_active' => in_array($status, ['pending', 'approved'], true)])->save();

        return $v->fresh();
    }

    // ---- প্রোডাক্ট অনুমোদন ----

    public function approveProduct(Product $p): void
    {
        $p->forceFill(['approval_status' => 'approved', 'approval_note' => null])->save();
    }

    public function rejectProduct(Product $p, string $note): void
    {
        if (trim($note) === '') {
            throw new RuntimeException('Write why — the vendor will see it.');
        }
        $p->forceFill(['approval_status' => 'rejected', 'approval_note' => mb_substr($note, 0, 255)])->save();
    }

    // ---- আয় ----

    /** অর্ডার ডেলিভারি: প্রতিটা ভেন্ডর-আইটেমের আয়ের লাইন (একবারই) */
    public function recordSale(Order $o): void
    {
        $o->loadMissing('items.product');
        $vendors = [];
        DB::transaction(function () use ($o, &$vendors) {
            foreach ($o->items->whereNotNull('vendor_id') as $item) {
                if ((float) VendorEarning::where('order_item_id', $item->id)->sum('qty') > 0.0005) {
                    continue; // আয় ধরা আছে; পুরোটা উল্টানো হয়ে থাকলে (ডেলিভারি undo) আবার ধরা হয়
                }
                $vendor = Vendor::find($item->vendor_id);
                if (! $vendor) {
                    continue;
                }
                $sale = round((float) $item->line_total, 2);
                [$type, $rate, $source] = $this->commission->rateFor($item->product, $vendor);
                $commission = CommissionService::compute($sale, \App\Support\Qty::of($item->qty), $type, $rate);
                $e = VendorEarning::create([
                    'vendor_id' => $vendor->id, 'order_id' => $o->id, 'order_item_id' => $item->id, 'type' => 'sale', 'qty' => \App\Support\Qty::of($item->qty),
                    'sale_amount' => $sale, 'commission_type' => $type, 'commission_rate' => $rate, 'commission_source' => $source,
                    'commission' => $commission, 'earning' => round($sale - $commission, 2),
                ]);
                $this->book($e, 'Order '.$o->order_no.' — '.$item->product_name.' ('.$vendor->shop_name.')');
                $vendors[$vendor->id] = $vendor;
            }
        });
        if ($this->settleDays() === 0) {
            foreach ($vendors as $v) {
                $this->settle($v, true);
            }
        }
    }

    /** একটা আইটেমের কিছু/সব পিস ফেরত (ডেলিভারির পর) — আনুপাতিক উল্টো লাইন; যতটা বিক্রি হয়েছিল তার বেশি নয় */
    public function reverseItem(OrderItem $item, float $qty, ?string $why = null): ?VendorEarning
    {
        return DB::transaction(function () use ($item, $qty, $why) {
            $sale = VendorEarning::where('order_item_id', $item->id)->where('type', 'sale')->lockForUpdate()->latest('id')->first();
            if (! $sale || $qty <= 0) {
                return null;
            }
            $left = round((float) VendorEarning::where('order_item_id', $item->id)->sum('qty'), 3); // বিক্রি − উল্টানো
            $q = min($qty, $left);
            if ($q <= 0) {
                return null;
            }
            $last = abs($left - $q) < 0.0005; // শেষ পিস: বাকি পুরোটা (পয়সার গরমিল না রাখতে)
            $part = fn (string $col) => $last
                ? -round((float) VendorEarning::where('order_item_id', $item->id)->sum($col), 2)
                : -round((float) $sale->{$col} * $q / $sale->qty, 2);
            $e = VendorEarning::create([
                'vendor_id' => $sale->vendor_id, 'order_id' => $sale->order_id, 'order_item_id' => $item->id, 'type' => 'reversal', 'qty' => -$q,
                'sale_amount' => $part('sale_amount'), 'commission_type' => $sale->commission_type, 'commission_rate' => $sale->commission_rate,
                'commission_source' => $sale->commission_source, 'commission' => $part('commission'), 'earning' => $part('earning'),
            ]);
            $this->book($e, 'Returned '.$q.' × '.$item->product_name.' — order '.$item->order?->order_no.($why ? ' ('.$why.')' : ''));

            return $e;
        });
    }

    /** ভুল ডেলিভারি উল্টানো: সেটেল না হলে লাইন আর তার ভাউচার দুটোই মুছে/উল্টে যায়; সেটেল হয়ে গেলে উল্টো লাইন */
    public function undoOrder(Order $o): void
    {
        DB::transaction(function () use ($o) {
            $rows = VendorEarning::where('order_id', $o->id)->lockForUpdate()->get();
            if ($rows->contains(fn ($e) => $e->status !== 'pending')) {
                $this->reverseOrder($o);

                return;
            }
            foreach ($rows as $e) {
                app(\App\Services\Accounting\Ledger::class)->reverseFor($e, 'vendor.'.$e->type, 'delivery undone');
                $e->delete();
            }
        });
    }

    /** পুরো অর্ডার ডেলিভারির পর ফেরত */
    public function reverseOrder(Order $o): void
    {
        foreach ($o->loadMissing('items')->items->whereNotNull('vendor_id') as $item) {
            $this->reverseItem($item, \App\Support\Qty::of($item->qty), 'order returned');
        }
    }

    /**
     * সেটেলমেন্ট: হোল্ডের দিন পার হওয়া pending লাইন → ভেন্ডর ওয়ালেট (একটা লেনদেন)। $force = হোল্ড না দেখে সব।
     * @return int কতজন ভেন্ডর সেটেল হলো
     */
    public function settle(?Vendor $only = null, bool $force = false): int
    {
        $cut = now()->subDays($this->settleDays());
        $ids = VendorEarning::where('status', 'pending')->when($only, fn ($q) => $q->where('vendor_id', $only->id))
            ->when(! $force, fn ($q) => $q->where('created_at', '<=', $cut))->distinct()->pluck('vendor_id');
        $n = 0;
        foreach ($ids as $vid) {
            DB::transaction(function () use ($vid, $cut, $force, &$n) {
                $rows = VendorEarning::where('vendor_id', $vid)->where('status', 'pending')
                    ->when(! $force, fn ($q) => $q->where('created_at', '<=', $cut))->lockForUpdate()->get();
                if ($rows->isEmpty()) {
                    return;
                }
                $sum = round((float) $rows->sum('earning'), 2);
                $tx = null;
                if ($sum != 0.0) {
                    $orders = Order::whereIn('id', $rows->pluck('order_id')->unique())->pluck('order_no')->take(8)->implode(', ');
                    $tx = $this->wallet->move(Vendor::findOrFail($vid), $sum, $sum > 0 ? 'earning' : 'earning_reversal', null,
                        $rows->count().' line(s) — '.$orders, null, null, 'vendor_payable', true);
                }
                VendorEarning::whereKey($rows->modelKeys())->update(['status' => 'settled', 'settled_at' => now(), 'wallet_transaction_id' => $tx?->id]);
                $n++;
            });
        }

        return $n;
    }

    // ---- টাকা তোলা ----

    public function available(Vendor $v): float
    {
        return $this->wallet->balanceOf($v);
    }

    public function pendingEarnings(Vendor $v): float
    {
        return round((float) $v->earnings()->where('status', 'pending')->sum('earning'), 2);
    }

    public function requestPayout(Vendor $v, float $amount, ?string $note = null): VendorPayout
    {
        $amount = round($amount, 2);
        if (! $v->isApproved()) {
            throw new RuntimeException('Your shop is not approved yet.');
        }
        if (! $v->payout_method || ! $v->payout_account) {
            throw new RuntimeException('Add your payout method and account number in Shop profile first.');
        }
        if ($amount <= 0 || $amount < $this->minPayout()) {
            throw new RuntimeException('Minimum withdrawal is ৳'.number_format($this->minPayout(), 2).'.');
        }
        if (VendorPayout::where('vendor_id', $v->id)->where('status', 'requested')->exists()) {
            throw new RuntimeException('You already have a withdrawal waiting. Wait until it is paid.');
        }

        return DB::transaction(function () use ($v, $amount, $note) {
            $p = VendorPayout::create([
                'payout_no' => VendorPayout::nextNumber(), 'vendor_id' => $v->id, 'amount' => $amount,
                'method' => $v->payout_method, 'account' => $v->payout_account, 'note' => $note ? mb_substr($note, 0, 255) : null,
            ]);
            // টাকা এখনই ওয়ালেট থেকে আটকে রাখা (ব্যালেন্সের বেশি হলে এখানেই থামে)
            $this->wallet->move($v, -$amount, 'payout', $p, $p->payout_no.' requested', null, null, 'vendor_payable');

            return $p;
        });
    }

    public function payPayout(VendorPayout $p, int $accountId, ?string $reference = null, ?User $by = null): VendorPayout
    {
        return DB::transaction(function () use ($p, $accountId, $reference, $by) {
            $p = VendorPayout::lockForUpdate()->findOrFail($p->id);
            if ($p->status !== 'requested') {
                throw new RuntimeException('This withdrawal is already '.strtolower(VendorPayout::STATUSES[$p->status] ?? $p->status).'.');
            }
            $account = Account::findOrFail($accountId);
            $p->update(['status' => 'paid', 'paid_from_account_id' => $account->id, 'reference' => $reference, 'decided_at' => now(), 'decided_by' => $by?->id ?? auth()->id()]);
            $this->post($p, 'vendor.payout', 'Paid '.$p->payout_no.' to '.$p->vendor?->shop_name, [
                ['account' => $this->coa->get('vendor_payable'), 'debit' => (float) $p->amount, 'memo' => $p->vendor?->shop_name],
                ['account' => $account, 'credit' => (float) $p->amount, 'memo' => $reference],
            ]);

            return $p;
        });
    }

    public function rejectPayout(VendorPayout $p, string $note, ?User $by = null): VendorPayout
    {
        return DB::transaction(function () use ($p, $note, $by) {
            $p = VendorPayout::lockForUpdate()->findOrFail($p->id);
            if ($p->status !== 'requested') {
                throw new RuntimeException('Only a waiting withdrawal can be rejected.');
            }
            $p->update(['status' => 'rejected', 'note' => mb_substr(trim($note) ?: 'Rejected', 0, 255), 'decided_at' => now(), 'decided_by' => $by?->id ?? auth()->id()]);
            $this->wallet->move($p->vendor, (float) $p->amount, 'payout_reversal', $p, $p->payout_no.' rejected — '.$p->note, null, $by, 'vendor_payable');

            return $p;
        });
    }

    /** স্টেটমেন্ট: সময়ের শুরুর ব্যালেন্স + লেনদেন */
    public function statement(Vendor $v, string $from, string $to): array
    {
        $w = $this->wallet->walletFor($v);
        $opening = (float) WalletTransaction::where('wallet_id', $w->id)->where('created_at', '<', $from.' 00:00:00')->sum('amount');
        $rows = WalletTransaction::where('wallet_id', $w->id)->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->orderBy('id')->get();
        $earn = VendorEarning::where('vendor_id', $v->id)->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59']);

        return [
            'opening' => round($opening, 2), 'rows' => $rows, 'closing' => round($opening + (float) $rows->sum('amount'), 2),
            'sales' => round((float) (clone $earn)->sum('sale_amount'), 2), 'commission' => round((float) (clone $earn)->sum('commission'), 2),
            'earning' => round((float) (clone $earn)->sum('earning'), 2),
        ];
    }

    // ---- হিসাব ----

    private function book(VendorEarning $e, string $narration): void
    {
        $amt = abs((float) $e->earning);
        $lines = [['account' => $this->coa->get('vendor_cost'), 'debit' => $amt], ['account' => $this->coa->get('vendor_payable'), 'credit' => $amt, 'memo' => $e->vendor?->shop_name]];
        if ((float) $e->earning < 0) {
            $lines = [['account' => $this->coa->get('vendor_payable'), 'debit' => $amt, 'memo' => $e->vendor?->shop_name], ['account' => $this->coa->get('vendor_cost'), 'credit' => $amt]];
        }
        $this->post($e, 'vendor.'.$e->type, $narration, $lines);
    }

    private function post(Model $source, string $event, string $narration, array $lines): void
    {
        if (! AutoPoster::on() || collect($lines)->sum(fn ($l) => (float) ($l['debit'] ?? 0)) <= 0) {
            return;
        }
        try {
            app(Ledger::class)->post(now(), $lines, ['type' => 'auto', 'source' => $source, 'event' => $event, 'narration' => $narration]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
