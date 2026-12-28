<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use \App\Models\Concerns\BelongsToBranch;

    /** গুদামের শাখা (Multi-branch) */
    public function branchForNew(): ?int
    {
        return $this->warehouse_id ? \App\Models\Warehouse::withoutGlobalScope('branch')->whereKey($this->warehouse_id)->value('branch_id') : null;
    }
    use SoftDeletes;

    protected static function booted(): void
    {
        // জেলা/থানা বদলালে পুরনো Pathao city/zone/area আর মেলে না — মুছে দাও (একসাথে দিলে রাখো)
        static::saving(function (Order $o) {
            if ($o->exists && $o->isDirty(['district', 'upazila']) && ! $o->isDirty(['pathao_city_id', 'pathao_zone_id'])) {
                $o->pathao_city_id = $o->pathao_zone_id = $o->pathao_area_id = null;
            }
        });
    }

    // সোর্স — অ্যাডমিনে ব্যাজ হিসেবে দেখায়
    public const SOURCE_WEBSITE = 'website';
    public const SOURCE_LANDING = 'landing_page';
    public const SOURCE_WHATSAPP = 'whatsapp';
    public const SOURCE_FACEBOOK = 'facebook';
    public const SOURCE_PHONE = 'phone';
    public const SOURCE_ADMIN = 'admin'; // অ্যাডমিন থেকে সরাসরি (দোকান/অন্যভাবে আসা)
    public const SOURCE_POS = 'pos'; // দোকানের কাউন্টারে বিক্রি (POS মডিউল)
    public const SOURCE_FIELD = 'field'; // SR (ফিল্ড সেলস) দোকান থেকে নেয়া অর্ডার (মডিউল field_sales, v1.32.0)
    public const SOURCE_SUBSCRIPTION = 'subscription'; // সাবস্ক্রিপশনের নিজে থেকে তৈরি অর্ডার (মডিউল preorder, v1.25.0)
    public const SOURCE_STORE = 'store'; // দোকানের বিক্রি, A4 ইনভয়েস (মডিউল store_sales, v1.35.0)

    /** দোকানে হাতে হাতে বিক্রি (কুরিয়ার নেই): POS + Sales — বাকি, ফেরত, রিপোর্টে একই নিয়ম */
    public const COUNTER_SOURCES = [self::SOURCE_POS, self::SOURCE_STORE];

    /** দোকানের বিক্রির ধরন (v1.37.0) */
    public const SALE_TYPES = ['cash' => 'Cash', 'credit' => 'Credit (due)', 'cheque' => 'Cheque', 'card' => 'Card', 'bank' => 'Bank', 'mixed' => 'Mixed'];

    public const SOURCES = [
        self::SOURCE_WEBSITE => 'Website',
        self::SOURCE_LANDING => 'Landing page',
        self::SOURCE_WHATSAPP => 'WhatsApp',
        self::SOURCE_FACEBOOK => 'Facebook',
        self::SOURCE_PHONE => 'Phone call',
        self::SOURCE_ADMIN => 'Admin',
        self::SOURCE_POS => 'POS',
        self::SOURCE_SUBSCRIPTION => 'Subscription',
        self::SOURCE_FIELD => 'Field sales (SR)',
        self::SOURCE_STORE => 'Sale (shop invoice)',
    ];

    public function isCounterSale(): bool
    {
        return in_array($this->source, self::COUNTER_SOURCES, true);
    }

    // স্ট্যাটাস
    public const PENDING = 'pending';
    public const ON_HOLD = 'on_hold';
    public const CONFIRMED = 'confirmed';
    public const PROCESSING = 'processing';
    public const SHIPPED = 'shipped';
    public const DELIVERED = 'delivered';
    public const PARTIAL_DELIVERED = 'partial_delivered';
    public const RETURNED = 'returned';
    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::PENDING => 'Pending',
        self::ON_HOLD => 'On hold',
        self::CONFIRMED => 'Confirmed',
        self::SHIPPED => 'Shipped',
        self::PROCESSING => 'Processing',
        self::DELIVERED => 'Delivered',
        self::PARTIAL_DELIVERED => 'Partially delivered',
        self::RETURNED => 'Returned',
        self::CANCELLED => 'Cancelled',
    ];

    /**
     * কোন স্ট্যাটাস থেকে কোথায় যাওয়া যায় (plan.md §৫.২)।
     * Shipped = কুরিয়ারে এন্ট্রি হয়েছে (In review), Processing = কুরিয়ার ডেলিভারির কাজ শুরু করেছে (v1.21.0, মালিকের নির্দেশ)।
     */
    public const TRANSITIONS = [
        self::PENDING => [self::CONFIRMED, self::ON_HOLD, self::CANCELLED],
        self::ON_HOLD => [self::CONFIRMED, self::PENDING, self::CANCELLED],
        self::CONFIRMED => [self::SHIPPED, self::ON_HOLD, self::CANCELLED],
        self::SHIPPED => [self::PROCESSING, self::DELIVERED, self::PARTIAL_DELIVERED, self::RETURNED],
        self::PROCESSING => [self::DELIVERED, self::PARTIAL_DELIVERED, self::RETURNED],
        self::DELIVERED => [self::RETURNED],
        self::PARTIAL_DELIVERED => [self::RETURNED],
        self::RETURNED => [],
        self::CANCELLED => [],
    ];

    /** স্টক ফেরত দেয়া হয় এই স্ট্যাটাসে গেলে */
    public const STOCK_RELEASING = [self::CANCELLED, self::RETURNED];

    protected $guarded = ['id'];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'delivery_charge' => 'decimal:2',
        'discount' => 'decimal:2',
        'offer_discount' => 'decimal:2',
        'offers' => 'array',
        'total' => 'decimal:2',
        'advance_paid' => 'decimal:2',
        'cod_amount' => 'decimal:2',
        'is_duplicate_suspect' => 'boolean',
        'is_preorder' => 'boolean',
        'is_wholesale' => 'boolean',
        'requires_advance' => 'boolean',
        'stock_released' => 'boolean',
        'confirmed_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** যার ওয়ালেট থেকে দাম কাটা হয়েছে (লগইন করা ক্রেতা; চেকআউটের ফোনের কাস্টমার নাও হতে পারে) */
    public function walletCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'wallet_customer_id');
    }

    /** সাবস্ক্রিপশনের অর্ডার হলে (মডিউল preorder) */
    public function subscription(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest('id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->latest('id');
    }

    public function latestShipment(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Shipment::class)->latestOfMany();
    }

    public function fraudCheck(): BelongsTo
    {
        return $this->belongsTo(FraudCheck::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    /** POS/ম্যানুয়াল টাকা পাওয়া (একাধিক পদ্ধতি, বাকি আদায়) */
    public function orderPayments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class);
    }

    /** POS অর্ডারের বাকি (মোট − পাওয়া টাকা − ওয়ালেট − ফেরত মালের যে দাম টাকায় ফেরত দেয়া হয়নি) */
    public function posDue(): float
    {
        $credit = (float) \Illuminate\Support\Facades\DB::query()->fromSub(self::returnCreditSql($this->id), 'rc')->value('credit');

        return max(0, round((float) $this->total - (float) $this->orderPayments()->where('method', '!=', 'wallet')->sum('amount') - (float) $this->wallet_used - $credit, 2));
    }

    /**
     * অর্ডার প্রতি রিটার্নের ক্রেডিট (order_id, credit): গ্রহণ করা (received/completed) রিটার্নের মালের দাম − যা টাকায় ফেরত দেয়া হয়েছে।
     * ধারের বিলে মাল ফেরত, টাকা ফেরত "No refund" → বাকি কমে। বদলে দেয়া (exchange) বাদ — দাম নতুন অর্ডারে গেছে।
     */
    public static function returnCreditSql(?int $orderId = null, ?int $exceptReturnId = null): \Illuminate\Database\Query\Builder
    {
        $per = \Illuminate\Support\Facades\DB::table('return_requests as rr')->join('return_items as ri', 'ri.return_request_id', '=', 'rr.id')->join('orders as ro', 'ro.id', '=', 'rr.order_id')
            ->when($orderId, fn ($q) => $q->where('rr.order_id', $orderId))
            ->when($exceptReturnId, fn ($q) => $q->where('rr.id', '!=', $exceptReturnId))
            ->whereIn('rr.status', ['received', 'completed'])->where(fn ($q) => $q->whereNull('rr.refund_method')->orWhere('rr.refund_method', '!=', 'exchange'))
            ->groupBy('rr.id', 'rr.order_id', 'rr.refund_amount', 'ro.subtotal', 'ro.total', 'ro.delivery_charge')
            // বিলের ছাড়/আলাদা VAT আনুপাতিক: ১০০ ছাড়ে ২×৫০০ = ৯০০-র বিলে একটা ফেরত = ৪৫০
            ->selectRaw('rr.order_id, round(sum(ri.qty * ri.unit_price) * (case when ro.subtotal > 0 then greatest(0, ro.total - ro.delivery_charge) / ro.subtotal else 1 end), 2) - coalesce(rr.refund_amount, 0) c');

        return \Illuminate\Support\Facades\DB::query()->fromSub($per, 'x')
            ->selectRaw('x.order_id, sum(case when x.c > 0 then x.c else 0 end) credit')->groupBy('x.order_id');
    }

    /** Due book: বাকি বিলের কিস্তি */
    public function dueInstalments(): HasMany
    {
        return $this->hasMany(DueInstalment::class);
    }

    /** অটো কল (plan.md §৯.ক) */
    public function autoCalls(): HasMany
    {
        return $this->hasMany(AutoCall::class);
    }

    public function latestAutoCall(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(AutoCall::class)->latestOfMany();
    }

    public function calls(): HasMany
    {
        return $this->hasMany(OrderCall::class)->latest('id');
    }

    public function lastCall(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OrderCall::class)->latestOfMany();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** কোন affiliate-এর লিংক থেকে এলো (মডিউল affiliate, v1.44.0) */
    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class)->withTrashed();
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function allowedNextStatuses(): array
    {
        return self::TRANSITIONS[$this->status] ?? [];
    }

    public function canTransitionTo(string $to): bool
    {
        return in_array($to, $this->allowedNextStatuses(), true);
    }

    /** থ্যাংক-ইউ পেজের জন্য সই করা টোকেন (অর্ডার নম্বর অনুমান করে অন্যের অর্ডার দেখা যাবে না) */
    /** ডেমো ডাটা (demo:purge মুছবে) — এতে কোনো মেসেজ, কুরিয়ার API বা Facebook ইভেন্ট যায় না */
    public function isDemo(): bool
    {
        return DemoRecord::has($this);
    }

    public function publicToken(): string
    {
        return substr(hash_hmac('sha256', $this->order_no.'|'.$this->phone, (string) config('app.key')), 0, 32);
    }
}
