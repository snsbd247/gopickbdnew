<?php

namespace App\Services\Pos;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PosCashMovement;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Order\CheckoutException;
use App\Services\Order\OrderNumberGenerator;
use App\Services\Order\PriceCalculator;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Support\Phone;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * POS (দোকানের কাউন্টার) — plan.md §১৪.খ।
 * - বিক্রি একই `orders` টেবিলে (`source = pos`), সাথে সাথে Delivered (হাতে দেয়া)।
 * - দাম সবসময় সার্ভারে (PriceCalculator); কাউন্টার শুধু প্রোডাক্ট/পরিমাণ/ছাড় পাঠায়।
 * - স্টক কাউন্টারের দোকান (গুদাম) থেকে কমে।
 * - টাকা `order_payments`-এ (একাধিক পদ্ধতি); বাকি থাকলে কাস্টমার লাগবে, পরে "Due collection"।
 * - হিসাব (Accounting চালু থাকলে): ডেলিভারিতে বিক্রি + Customer receivable, প্রতিটা পেমেন্টে Cash/Bank/বিকাশ ← receivable।
 */
class PosService
{
    public const WALK_IN_PHONE = '00000000000';

    public const MAX_QTY = 999;

    // সেটিং
    public const MAX_DISCOUNT = 'pos.max_discount_percent';   // ক্যাশিয়ার সর্বোচ্চ কত % ছাড় দিতে পারে (ম্যানেজারের সীমা নেই)

    public const ALLOW_DUE = 'pos.allow_due';                // বাকিতে বিক্রি

    public const PAPER = 'pos.paper';                         // 80 / 58 mm

    public const FOOTER = 'pos.receipt_footer';

    // রসিদ প্রিন্ট (plan.md §১৪.ঘ)
    public const AUTO_PRINT = 'pos.auto_print';               // বিক্রি শেষে নিজে থেকে প্রিন্ট (ডিফল্ট চালু)

    public const PRINT_TYPE = 'pos.print_type';               // বিক্রি শেষে কোনটা: 'receipt' (থার্মাল) বা 'a4' (ইনভয়েস) — মালিক 2026-12-04

    public const COPIES = 'pos.copies';                       // ১ বা ২

    public const SHOW_LOGO = 'pos.receipt_logo';              // রসিদে লোগো (ডিফল্ট চালু)

    public const SOUND = 'pos.scan_sound';                    // স্ক্যানের বিপ (ডিফল্ট চালু)

    // ওজন-লেবেল পাল্লার বারকোড (plan.md §১৪.ঙ-ক): EAN-13 = প্রিফিক্স + পণ্যের কোড + মান + চেক ডিজিট
    public const SCALE_ON = 'pos.scale_barcode';              // চালু/বন্ধ

    public const SCALE_PREFIX = 'pos.scale_prefix';           // যেমন "2" বা "21"

    public const SCALE_CODE_LEN = 'pos.scale_code_len';       // পণ্যের কোডের ঘর (ডিফল্ট ৫)

    public const SCALE_VALUE = 'pos.scale_value';             // 'weight' (গ্রাম) বা 'price' (পয়সা)

    public function __construct(
        private PriceCalculator $calculator,
        private StockService $stock,
        private SettingsRepository $settings,
    ) {}

    /** এক লাইনে সর্বোচ্চ; ওষুধ পিসে গোনা হয় বলে ফার্মেসিতে অনেক বেশি */
    public static function maxQty(): int
    {
        return \App\Services\Pharmacy\Pharmacy::on() ? \App\Services\Pharmacy\Pharmacy::MAX_QTY : self::MAX_QTY;
    }

    public static function on(): bool
    {
        return Modules::enabled('pos');
    }

    // ---------- শিফট ----------

    public function currentSession(User $u): ?PosSession
    {
        return PosSession::with('terminal.warehouse')->where('user_id', $u->id)->whereNull('closed_at')->latest('id')->first();
    }

    public function openSession(PosTerminal $t, User $u, float $openingCash): PosSession
    {
        if (! $t->is_active) {
            throw new RuntimeException('This counter is not active.');
        }

        return DB::transaction(function () use ($t, $u, $openingCash) {
            PosTerminal::whereKey($t->id)->lockForUpdate()->first();
            if ($s = $t->openSession()) {
                if ($s->user_id !== $u->id) {
                    throw new RuntimeException('This counter is already open by '.($s->user?->name ?? 'another user').'.');
                }

                return $s;
            }
            if ($this->currentSession($u)) {
                throw new RuntimeException('You already have an open shift on another counter. Close it first.');
            }

            return PosSession::create(['pos_terminal_id' => $t->id, 'user_id' => $u->id, 'opened_at' => now(), 'opening_cash' => round(max(0, $openingCash), 2)]);
        });
    }

    /** @return array{opening:float,cash_sales:float,cash_in:float,cash_out:float,cash_refunds:float,expected:float,by_method:array,orders:int,sales:float,discount:float,due:float} */
    public function summary(PosSession $s): array
    {
        $pays = OrderPayment::where('pos_session_id', $s->id)->get();
        $byMethod = $pays->groupBy('method')->map(fn ($g) => round($g->sum(fn ($p) => (float) $p->amount), 2))->all();
        $orders = Order::where('pos_session_id', $s->id)->get(['id', 'total', 'discount', 'wallet_used']);
        $moves = PosCashMovement::where('pos_session_id', $s->id)->get();
        $cashIn = round($moves->where('type', 'in')->sum(fn ($m) => (float) $m->amount), 2);
        $cashOut = round($moves->where('type', 'out')->sum(fn ($m) => (float) $m->amount), 2);
        $cash = (float) ($byMethod['cash'] ?? 0);
        // রিটার্নে ড্রয়ার থেকে ফেরত দেয়া ক্যাশ
        $refunds = round((float) \App\Models\ReturnRequest::where('pos_session_id', $s->id)->where('refund_method', 'cash')->sum('refund_amount'), 2);
        $paidForOrders = OrderPayment::whereIn('order_id', $orders->pluck('id'))->where('method', '!=', 'wallet')->sum('amount');

        return [
            'opening' => (float) $s->opening_cash,
            'cash_sales' => $cash,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'cash_refunds' => $refunds,
            'expected' => round((float) $s->opening_cash + $cash + $cashIn - $cashOut - $refunds, 2),
            'by_method' => $byMethod,
            'orders' => $orders->count(),
            'sales' => round($orders->sum(fn ($o) => (float) $o->total), 2),
            'discount' => round($orders->sum(fn ($o) => (float) $o->discount), 2),
            'due' => max(0, round($orders->sum(fn ($o) => (float) $o->total - (float) $o->wallet_used) - (float) $paidForOrders, 2)),
            'due_collected' => round($pays->where('is_due_collection', true)->sum(fn ($p) => (float) $p->amount), 2),
        ];
    }

    public function closeSession(PosSession $s, float $countedCash, ?string $note = null): PosSession
    {
        return DB::transaction(function () use ($s, $countedCash, $note) {
            $s = PosSession::lockForUpdate()->findOrFail($s->id);
            if (! $s->isOpen()) {
                throw new RuntimeException('This shift is already closed.');
            }
            $expected = $this->summary($s)['expected'];
            $counted = round(max(0, $countedCash), 2);
            $s->update(['closed_at' => now(), 'expected_cash' => $expected, 'closing_cash' => $counted,
                'difference' => round($counted - $expected, 2), 'note' => $note ? mb_substr($note, 0, 255) : null]);
            app(\App\Services\Accounting\AutoPoster::class)->posShiftClosed($s);

            return $s;
        });
    }

    /**
     * ড্রয়ারে ক্যাশ রাখা/তোলা। $purpose দিলে হিসাবে ওঠে (PosCashMovement::PURPOSES, মালিকের অনুরোধ 2026-12-04):
     * খরচ হলে একটা Expense তৈরি হয় (Expenses তালিকা আর লাভ-ক্ষতিতে দেখায়), বাকিগুলো সরাসরি ভাউচার।
     */
    public function cashMovement(PosSession $s, string $type, float $amount, ?string $reason, User $u, ?string $purpose = null, ?int $expenseCategoryId = null): PosCashMovement
    {
        if (! $s->isOpen() || ! in_array($type, ['in', 'out'], true) || $amount <= 0) {
            throw new RuntimeException('Invalid cash entry.');
        }
        if ($purpose !== null && ! isset(PosCashMovement::PURPOSES[$type][$purpose])) {
            throw new RuntimeException('Choose what the cash is for.');
        }
        $category = $purpose === 'expense' ? \App\Models\ExpenseCategory::find($expenseCategoryId) : null;
        if ($purpose === 'expense' && ! $category) {
            throw new RuntimeException('Choose the expense category.');
        }
        $reason = trim((string) $reason) !== '' ? mb_substr(trim((string) $reason), 0, 191) : null;

        return DB::transaction(function () use ($s, $type, $amount, $reason, $u, $purpose, $category) {
            $expense = $category ? \App\Models\Expense::create([
                'expense_category_id' => $category->id, 'expense_date' => now()->toDateString(), 'amount' => round($amount, 2),
                'method' => 'cash', 'reference' => 'POS shift #'.$s->id, 'note' => $reason, 'created_by' => $u->id,
            ]) : null;
            $m = PosCashMovement::create(['pos_session_id' => $s->id, 'type' => $type, 'amount' => round($amount, 2), 'purpose' => $purpose,
                'expense_id' => $expense?->id, 'reason' => $reason, 'user_id' => $u->id]);
            // খরচের ভাউচার Expense নিজেই করে; বাকি কারণগুলো এখানে
            if ($purpose !== null && $purpose !== 'expense') {
                app(\App\Services\Accounting\AutoPoster::class)->posCashMoved($m);
            }

            return $m;
        });
    }

    // ---------- দাম ----------

    /**
     * কার্টের হিসাব (দেখানোর জন্য আর বিক্রির সময় একই ফাংশন)।
     * @param  array<int, array{product_id:int, variant_id?:?int, qty:int}>  $items
     */
    public function quote(PosSession $s, array $items, float $discount = 0, ?string $coupon = null, ?string $phone = null, bool $lock = false, ?User $by = null): array
    {
        return $this->quoteAt((int) $s->terminal->warehouse_id, $items, $discount, $coupon, $phone, $lock, $by);
    }

    /** একই হিসাব, নির্দিষ্ট গুদামের স্টক দেখে (POS-এর কাউন্টার বা Sales-এর বাছাই করা দোকান) */
    public function quoteAt(int $whId, array $items, float $discount = 0, ?string $coupon = null, ?string $phone = null, bool $lock = false, ?User $by = null, string $limitAbility = 'pos', ?int $groupId = null): array
    {
        $discount = round(max(0, $discount), 2);
        $tier = \App\Services\Membership\Membership::tierFor($phone); // মেম্বারের ধাপ (মডিউল membership)
        $q = $this->calculator->quote($items, null, $coupon ?: null, $phone, $lock, maxQty: self::maxQty(), extraDiscount: $discount,
            wholesale: \App\Services\Wholesale\Wholesale::dealerByPhone($phone) !== null, // ডিলারের দাম (মডিউল wholesale)
            group: \App\Services\Sales\GroupPricing::groupFor($phone, $groupId), // কাস্টমার গ্রুপের দাম (v1.37.0)
            memberPercent: (float) ($tier?->discount_percent ?? 0),
            mrpWarehouse: \App\Services\Pharmacy\Pharmacy::on() ? $whId : null, // ব্যাচের MRP
            offers: \App\Sync\Node::isLocal() ? null : 'pos'); // অফার (মডিউল offers) — শুধু মূল সাইটে
        $q['group'] = \App\Services\Sales\GroupPricing::groupFor($phone, $groupId)?->name;
        $q['member_tier'] = $tier?->name;
        // ক্যাশিয়ারের ছাড়ের সীমা: কুপনের পরের দামের সর্বোচ্চ X% (ম্যানেজার/সুপার অ্যাডমিনের সীমা নেই)
        if ($discount > 0 && ! \App\Support\Permissions::allows($by, $limitAbility, 'discount')) {
            $couponPart = max(0, (float) $q['discount'] - $discount);
            $base = max(0, (float) $q['subtotal'] - $couponPart);
            $maxPct = (float) $this->settings->get(self::MAX_DISCOUNT, 10);
            if ($discount > round($base * $maxPct / 100, 2)) {
                $q['errors']['discount'] = 'Discount is more than '.rtrim(rtrim(number_format($maxPct, 2), '0'), '.').'% — ask a manager.';
            }
        }
        $q['manual_discount'] = $discount;

        // দোকানের স্টক (কাউন্টারের গুদাম) — অন্য গুদামের মাল এখান থেকে বিক্রি নয়
        foreach ($q['lines'] as $k => $line) {
            if (! isset($line['unit_price'])) { // পাওয়া যায়নি / ভ্যারিয়েন্ট বাছাই হয়নি — calculator আগেই error দিয়েছে
                continue;
            }
            $have = $this->stock->qtyIn($whId, (int) $line['product_id'], $line['variant_id'] ?? null);
            $q['lines'][$k]['shop_stock'] = $have;
            if ($have + 0.0005 < (float) $line['qty']) {
                $q['errors']["items.$k"] = $have > 0
                    ? 'Only '.Qty::label($have, $line['unit'] ?? null).' of '.$line['name'].' in this shop.'
                    : $line['name'].' is out of stock in this shop.';
            }
        }

        return $q;
    }

    // ---------- বিক্রি ----------

    /**
     * @param  array{items:array, discount?:float, coupon?:?string, phone?:?string, name?:?string, note?:?string,
     *               payments:array<int, array{method:string, amount:float, tendered?:?float, reference?:?string}>}  $data
     */
    public function checkout(PosSession $s, array $data, User $by): Order
    {
        if (! self::on()) {
            throw new CheckoutException('pos', 'POS is turned off.');
        }
        if (! $s->isOpen() || $s->user_id !== $by->id) {
            throw new CheckoutException('session', 'Open your shift first.');
        }
        return $this->sell([
            'session' => $s,
            'source' => Order::SOURCE_POS,
            'warehouse_id' => (int) $s->terminal->warehouse_id,
            'branch_id' => $s->terminal->branch_id,
            'label' => 'POS sale — '.$s->terminal->name,
        ], $data, $by);
    }

    /**
     * দোকানের বিক্রির মূল কাজ — POS আর Sales (মডিউল store_sales) দুটোই এটা দিয়ে:
     * দাম সার্ভারে, স্টক কমে, সিরিয়াল, কাস্টমার, পেমেন্ট/বাকি, Delivered, হিসাব (observer)।
     *
     * @param  array{session?:?PosSession, source:string, warehouse_id:int, branch_id:?int, label:string, order_no?:callable,
     *               customer_required?:bool, ability?:string}  $ctx
     */
    public function sell(array $ctx, array $data, User $by): Order
    {
        $phone = ! empty($data['phone']) ? Phone::normalize((string) $data['phone']) : null;
        if (! empty($data['phone']) && ! $phone) {
            throw new CheckoutException('phone', 'Invalid phone number.');
        }
        if (! empty($ctx['customer_required']) && ! $phone) {
            throw new CheckoutException('phone', 'Enter the customer\'s phone number.');
        }

        return OrderNumberGenerator::retryOnDuplicate(fn () => DB::transaction(function () use ($ctx, $data, $by, $phone) {
            $s = null;
            if (! empty($ctx['session'])) {
                $s = PosSession::with('terminal.warehouse')->lockForUpdate()->findOrFail($ctx['session']->id);
                if (! $s->isOpen()) {
                    throw new CheckoutException('session', 'This shift is closed.');
                }
            }
            $whId = (int) $ctx['warehouse_id'];
            $q = $this->quoteAt($whId, $data['items'] ?? [], (float) ($data['discount'] ?? 0), $data['coupon'] ?? null, $phone, lock: true, by: $by, limitAbility: $ctx['ability'] ?? 'pos',
                groupId: ! empty($data['customer_group_id']) ? (int) $data['customer_group_id'] : null);
            if ($q['errors']) {
                $f = array_key_first($q['errors']);
                throw new CheckoutException($f, $q['errors'][$f]);
            }
            if (! $q['lines']) {
                throw new CheckoutException('items', 'The cart is empty.');
            }
            // সিরিয়ালের পণ্য (মডিউল serials): প্রতিটা পিস স্ক্যান করা, এই দোকানের স্টকে
            $serials = [];
            foreach ($data['items'] ?? [] as $in) {
                if (\App\Services\Serial\Serials::tracked((int) ($in['product_id'] ?? 0))) {
                    try {
                        app(\App\Services\Serial\Serials::class)->checkPosLine($in, $whId);
                    } catch (RuntimeException $e) {
                        throw new CheckoutException('items', $e->getMessage());
                    }
                    $serials[(int) $in['product_id'].'-'.(int) ($in['variant_id'] ?? 0)] = array_values((array) ($in['serials'] ?? []));
                }
            }
            $rx = \App\Services\Pharmacy\Pharmacy::on() ? app(\App\Services\Pharmacy\Pharmacy::class)->checkRx($q['lines'], $data['rx'] ?? null) : null; // প্রেসক্রিপশন
            $total = round((float) $q['total'], 2);

            // বিক্রির ধরন (v1.37.0): Cash/Card/Bank = পুরো টাকা (বা দেয়া অঙ্ক) ওই পদ্ধতিতে; Credit = সব বাকি; Cheque = পাস না হওয়া পর্যন্ত বাকি; Mixed = ভাগ করে
            $saleType = isset($data['sale_type']) && $data['sale_type'] !== '' ? (string) $data['sale_type'] : null;
            if ($saleType !== null) {
                if (! array_key_exists($saleType, Order::SALE_TYPES)) {
                    throw new CheckoutException('sale_type', 'Choose how the sale is paid.');
                }
                if (in_array($saleType, ['credit', 'cheque'], true)) {
                    if (! $phone) {
                        throw new CheckoutException('phone', 'For a credit or cheque sale, enter the customer\'s phone.');
                    }
                    $data['payments'] = [];
                } elseif ($saleType !== 'mixed') {
                    $given = array_values(array_filter((array) ($data['payments'] ?? []), fn ($p) => (float) ($p['amount'] ?? 0) > 0));
                    $amt = $given ? round(array_sum(array_map(fn ($p) => (float) $p['amount'], $given)), 2) : $total;
                    $data['payments'] = $amt > 0 ? [['method' => $saleType, 'amount' => $amt, 'tendered' => $given[0]['tendered'] ?? null,
                        'reference' => $data['reference'] ?? ($given[0]['reference'] ?? null)]] : [];
                }
            }

            // কাস্টমার: ফোন দিলে নিজের রেকর্ড, না দিলে "Walk-in"
            if ($phone) {
                $customer = Customer::firstOrNew(['phone' => $phone]);
                if ($customer->exists && $customer->is_blocked) {
                    throw new CheckoutException('phone', 'This customer is blocked.');
                }
                $customer->fill(['name' => trim((string) ($data['name'] ?? '')) ?: ($customer->name ?: 'Customer')]);
                // Sales: ঠিকানা আর ইমেইলও কাস্টমারের রেকর্ডে (নতুন হলে এখানেই তৈরি)
                foreach (['address', 'email'] as $k) {
                    if (array_key_exists($k, $data) && trim((string) $data[$k]) !== '') {
                        $customer->{$k} = mb_substr(trim((string) $data[$k]), 0, $k === 'email' ? 191 : 500);
                    }
                }
                if ($customer->isDirty('email') && $customer->email && Customer::where('email', $customer->email)->whereKeyNot($customer->id ?? 0)->exists()) {
                    $customer->email = $customer->getOriginal('email'); // অন্য কাস্টমারের ইমেইল হলে বদলায় না
                }
                // কাস্টমার গ্রুপ (v1.37.0): নতুন কাস্টমারে ফর্মে বাছাই করা, না হলে ডিফল্ট গ্রুপ
                if (! $customer->exists) {
                    $customer->customer_group_id = ! empty($data['customer_group_id']) ? (int) $data['customer_group_id'] : \App\Models\CustomerGroup::defaultId();
                }
                $customer->save();
            } else {
                $customer = Customer::firstOrCreate(['phone' => self::WALK_IN_PHONE], ['name' => 'Walk-in customer']);
            }

            // পেমেন্ট যাচাই
            $payments = [];
            $paid = 0.0;
            $wallet = 0.0;
            foreach ($data['payments'] ?? [] as $p) {
                $m = (string) ($p['method'] ?? '');
                $amt = round((float) ($p['amount'] ?? 0), 2);
                if ($amt <= 0) {
                    continue;
                }
                if (! array_key_exists($m, OrderPayment::METHODS)) {
                    throw new CheckoutException('payments', 'Unknown payment method.');
                }
                if ($m === 'wallet') {
                    if (! $phone || ! \App\Services\Wallet\WalletService::on()) {
                        throw new CheckoutException('payments', 'Wallet needs the customer\'s phone.');
                    }
                    $wallet += $amt;
                }
                $tendered = $m === 'cash' && isset($p['tendered']) && $p['tendered'] !== '' ? round((float) $p['tendered'], 2) : null;
                if ($tendered !== null && $tendered < $amt) {
                    throw new CheckoutException('payments', 'Cash given is less than the cash amount.');
                }
                $payments[] = ['method' => $m, 'amount' => $amt, 'tendered' => $tendered, 'reference' => isset($p['reference']) ? mb_substr(trim((string) $p['reference']), 0, 100) ?: null : null];
                $paid += $amt;
            }
            $paid = round($paid, 2);
            if ($paid > $total + 0.001) {
                throw new CheckoutException('payments', 'Payment is more than the bill. Put the extra cash in "Cash given" to show the change.');
            }
            $due = round($total - $paid, 2);
            if ($due > 0) {
                if (! $phone) {
                    throw new CheckoutException('payments', 'For a due (credit) sale, enter the customer\'s phone.');
                }
                if ($saleType !== 'cheque' && ! (bool) $this->settings->get(self::ALLOW_DUE, true)) {
                    throw new CheckoutException('payments', 'Due sales are turned off. Take full payment.');
                }
                // ডিলারের বাকির সীমা (মডিউল wholesale)
                if ($saleType !== 'cheque' && ($why = \App\Services\Wholesale\Wholesale::creditProblem($customer, $due))) {
                    throw new CheckoutException('payments', $why);
                }
            }

            $order = Order::create([
                'order_no' => isset($ctx['order_no']) ? ($ctx['order_no'])() : app(OrderNumberGenerator::class)->next($ctx['branch_id']),
                'branch_id' => $ctx['branch_id'], // কাউন্টারের / দোকানের শাখা
                'customer_id' => $customer->id,
                'source' => $ctx['source'],
                'sale_type' => $saleType,
                'pos_session_id' => $s?->id,
                'warehouse_id' => $whId,
                'created_by' => $by->id,
                'assigned_to' => $by->id,
                'name' => $customer->name,
                'phone' => $phone ?? self::WALK_IN_PHONE,
                'address' => trim((string) ($data['address'] ?? '')) ?: 'In-store — '.($s ? ($s->terminal->warehouse?->name ?? $s->terminal->name) : (\App\Models\Warehouse::withoutGlobalScope('branch')->whereKey($whId)->value('name') ?? 'shop')),
                'email' => $phone && ! empty($data['email']) ? mb_substr(trim((string) $data['email']), 0, 191) : null,
                'delivery_zone_id' => null,
                'area_type' => null,
                'subtotal' => $q['subtotal'],
                'delivery_charge' => 0,
                'discount' => $q['discount'],
                'offer_discount' => $q['offer_discount'] ?? 0,
                'offers' => ($q['offers'] ?? []) ?: null,
                'member_discount' => $q['member_discount'] ?? 0,
                'vat_amount' => $q['vat'] ?? 0,
                'total' => $total,
                'advance_paid' => 0,
                'cod_amount' => 0,
                'payment_method' => 'pos',
                'payment_status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
                'status' => Order::PENDING,
                'coupon_id' => $q['coupon']?->id,
                'coupon_code' => $q['coupon']?->code,
                'customer_note' => $data['note'] ?? null,
                'is_wholesale' => (bool) ($q['wholesale'] ?? false),
                'locale' => app()->getLocale(),
            ]);

            foreach ($q['lines'] as $line) {
                $created = $order->items()->create([
                    'product_id' => $line['product_id'],
                    'product_variant_id' => $line['variant_id'],
                    'offer_id' => $line['offer_id'] ?? null,
                    'is_gift' => ! empty($line['gift']),
                    'vendor_id' => Product::withTrashed()->whereKey($line['product_id'])->value('vendor_id'),
                    'product_name' => $line['name'],
                    'variant_label' => $line['variant_label'],
                    'sku' => $line['sku'],
                    'unit_price' => $line['unit_price'],
                    'unit_cost' => \App\Services\Accounting\CostResolver::unitCost($line['product_id'], $line['variant_id']),
                    'qty' => $line['qty'],
                    'unit' => $line['unit'] ?? null,
                    'line_total' => $line['line_total'],
                ]);
                if ($codes = $serials[(int) $line['product_id'].'-'.(int) ($line['variant_id'] ?? 0)] ?? null) {
                    app(\App\Services\Serial\Serials::class)->assign($created, $codes, $by, $whId);
                }
            }
            $this->stock->sellOrder($order->load('items'));
            if (! empty($q['offers'])) {
                app(\App\Services\Marketing\Offers::class)->record($order, $q);
            }
            if ($saleType === 'cheque') {
                try {
                    app(\App\Services\Sales\Cheques::class)->record($order, (array) ($data['cheque'] ?? []), $total, $by);
                } catch (RuntimeException $e) {
                    throw new CheckoutException('cheque', $e->getMessage());
                }
            }

            if ($c = $q['coupon']) {
                $ok = \App\Models\Coupon::whereKey($c->id)
                    ->where(fn ($w) => $w->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
                    ->increment('used_count');
                if (! $ok) {
                    throw new CheckoutException('coupon', 'This coupon is used up.');
                }
            }

            // ওয়ালেট: ব্যালান্স থেকে কাটা (হিসাব: ওয়ালেট দেনা ↓, কাস্টমারের পাওনা ↓)
            if ($wallet > 0) {
                app(\App\Services\Wallet\WalletService::class)->move($customer, -$wallet, 'order_payment', $order, ($s ? 'POS ' : 'Sale ').$order->order_no, 'customer_receivable', $by);
                $order->forceFill(['wallet_used' => $wallet, 'wallet_customer_id' => $customer->id])->save();
            }

            // হাতে দেয়া = Delivered (হিসাবের অটো-এন্ট্রি observer থেকে)
            $order->forceFill(['status' => Order::DELIVERED, 'confirmed_at' => now(), 'delivered_at' => now()])->save();
            if (\App\Services\Pharmacy\Pharmacy::on()) {
                app(\App\Services\Pharmacy\Pharmacy::class)->afterSale($order, $rx, $by);
            }
            app(\App\Services\Serial\Serials::class)->startWarranty($order); // POS: ওয়ারেন্টি বিক্রির দিন থেকে
            $customer->forceFill([
                'total_orders' => $customer->total_orders + 1,
                'delivered_orders' => $customer->delivered_orders + 1,
                'total_spent' => (float) $customer->total_spent + $total,
            ])->save();
            $order->histories()->create(['from_status' => null, 'to_status' => Order::DELIVERED,
                'note' => $ctx['label'], 'changed_by' => $by->id, 'source' => 'admin']);

            foreach ($payments as $p) {
                OrderPayment::create($p + ['order_id' => $order->id, 'pos_session_id' => $s?->id, 'received_by' => $by->id]);
            }

            if ($customer->member_no) {
                app(\App\Services\Membership\Membership::class)->refresh($customer); // এই বিক্রিতে পরের ধাপে উঠলে
            }
            DB::afterCommit(function () use ($order) {
                if (\App\Services\Wallet\WalletService::on() && $order->phone !== self::WALK_IN_PHONE) {
                    rescue(fn () => app(\App\Services\Wallet\WalletService::class)->cashbackOnDelivered($order->fresh()), report: true);
                }
                if (\App\Services\Marketplace\VendorService::on()) {
                    rescue(fn () => app(\App\Services\Marketplace\VendorService::class)->recordSale($order->fresh()), report: true);
                }
            });

            return $order->load('items', 'orderPayments');
        }));
    }

    // ---------- বাকি আদায় ----------

    /** কাস্টমারের বাকি POS অর্ডারগুলোতে (পুরনোটা আগে) টাকা বসানো; ফেরত: কত বসল */
    public function collectDue(Customer $c, float $amount, string $method, ?string $reference, User $by, ?PosSession $s = null): float
    {
        if ($amount <= 0 || ! array_key_exists($method, OrderPayment::METHODS) || $method === 'wallet') {
            throw new RuntimeException('Invalid payment.');
        }
        // POS/Due book: বাকির বেশি দিলে বাকিটুকুই নেয়া হয় (ক্যাশিয়ার ফেরত দেন); পুরনো বিল আগে — CustomerPayments (v1.36.0)
        $due = static::customerDue($c);
        if ($due <= 0) {
            throw new RuntimeException('This customer has no POS due.');
        }

        return app(\App\Services\Payments\CustomerPayments::class)
            ->receive($c, min(round($amount, 2), $due), $method, $reference, null, $by, $s, false)['applied'];
    }

    public static function customerDue(Customer $c): float
    {
        return round(Order::where('customer_id', $c->id)->whereIn('source', Order::COUNTER_SOURCES)
            ->whereIn('payment_status', ['unpaid', 'partial'])->where('status', Order::DELIVERED)->get()
            ->sum(fn (Order $o) => $o->posDue()), 2);
    }

    /** সব কাস্টমারের মোট বাকি (ড্যাশবোর্ড) */
    public static function totalDue(): float
    {
        return round(Order::whereIn('source', Order::COUNTER_SOURCES)->whereIn('payment_status', ['unpaid', 'partial'])
            ->where('status', Order::DELIVERED)->get()->sum(fn (Order $o) => $o->posDue()), 2);
    }

    // ---------- খোঁজা ----------

    /**
     * স্ক্যান করা কোড → [product_id, variant_id] (plan.md §১৪.ঘ)।
     * ক্রম: ভ্যারিয়েন্টের barcode → প্রোডাক্টের barcode → ভ্যারিয়েন্টের SKU → প্রোডাক্টের SKU →
     * লেবেলের নিজস্ব কোড `P{id}` / `P{id}-{variant}` (SKU না থাকলে লেবেলে এটা ছাপা হয়)।
     * ভ্যারিয়েন্টওয়ালা প্রোডাক্টের কোড মিললে variant_id null — স্ক্রিন তখন অপশন বাছতে দেয়।
     */
    public function findByCode(string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $visible = fn ($q) => $q->visible();
        if ($weighed = $this->fromScaleLabel($code)) {
            return $weighed;
        }
        foreach (['barcode', 'sku'] as $col) {
            if ($v = ProductVariant::where($col, $code)->whereHas('product', $visible)->first()) {
                return [$v->product_id, $v->id];
            }
            if ($p = Product::visible()->where($col, $code)->first()) {
                return [$p->id, null];
            }
        }
        if (preg_match('/^P(\d+)(?:-(\d+))?$/i', $code, $m)) {
            $p = Product::visible()->find((int) $m[1]);
            if ($p && isset($m[2])) {
                $v = ProductVariant::where('product_id', $p->id)->find((int) $m[2]);

                return $v ? [$p->id, $v->id] : null;
            }

            return $p ? [$p->id, null] : null;
        }

        return null;
    }

    /**
     * ওজন-লেবেল পাল্লার স্টিকার: 13 সংখ্যা, শুরুতে প্রিফিক্স। ফেরত [product_id, null, ওজন] বা null।
     * উদাহরণ (প্রিফিক্স 2, কোড ৫ ঘর, ওজন গ্রামে): 2 00012 01250 C → পণ্যের কোড 12, ১.২৫০ কেজি।
     */
    public function fromScaleLabel(string $code): ?array
    {
        if (! Qty::looseOn() || ! (bool) $this->settings->get(self::SCALE_ON, false) || ! preg_match('/^\d{13}$/', $code)) {
            return null;
        }
        $prefix = (string) $this->settings->get(self::SCALE_PREFIX, '2');
        $len = max(4, min(6, (int) $this->settings->get(self::SCALE_CODE_LEN, 5)));
        if ($prefix === '' || ! str_starts_with($code, $prefix)) {
            return null;
        }
        $item = ltrim(substr($code, strlen($prefix), $len), '0') ?: '0';
        $value = (int) substr($code, strlen($prefix) + $len, 12 - strlen($prefix) - $len);
        $p = Product::visible()->where('sold_by_weight', true)->get(['id', 'scale_code', 'price', 'sale_price', 'sold_by_weight', 'unit'])
            ->first(fn (Product $p) => $p->scale_code !== null && (ltrim($p->scale_code, '0') ?: '0') === $item);
        if (! $p || $value <= 0) {
            return null;
        }
        $qty = $this->settings->get(self::SCALE_VALUE, 'weight') === 'price'
            ? ($p->effectivePrice() > 0 ? Qty::of(($value / 100) / $p->effectivePrice()) : 0)
            : Qty::of(in_array($p->unit, ['g', 'ml'], true) ? $value : $value / 1000);

        return $qty > 0 ? [$p->id, null, $qty] : null;
    }
}
