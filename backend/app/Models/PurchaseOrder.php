<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** সাপ্লায়ারকে অর্ডার (মডিউল purchase_orders, v1.45.0) — স্টক আর হিসাব বদলায় শুধু Receive-এ তৈরি purchase দিয়ে */
class PurchaseOrder extends Model
{
    public const DRAFT = 'draft';
    public const SENT = 'sent';
    public const PARTIAL = 'partial';
    public const RECEIVED = 'received';
    public const CANCELLED = 'cancelled';

    public const STATES = [
        self::DRAFT => ['Draft', 'gray'], self::SENT => ['Sent', 'blue'], self::PARTIAL => ['Partly received', 'amber'],
        self::RECEIVED => ['Received', 'green'], self::CANCELLED => ['Cancelled', 'red'],
    ];

    /** মাল আসা বাকি */
    public const INCOMING = [self::SENT, self::PARTIAL];

    protected $fillable = ['order_no', 'token', 'supplier_id', 'warehouse_id', 'order_date', 'expected_on', 'status', 'total', 'note', 'sent_at', 'created_by'];

    protected $casts = ['order_date' => 'date', 'expected_on' => 'date', 'sent_at' => 'datetime', 'total' => 'float'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withoutGlobalScope('branch');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function purchases(): BelongsToMany
    {
        return $this->belongsToMany(Purchase::class, 'purchase_order_receipts')->withoutGlobalScope('branch');
    }

    public function canReceive(): bool
    {
        return in_array($this->status, [self::DRAFT, self::SENT, self::PARTIAL], true);
    }

    /** মাল আসার আগে পর্যন্ত বদলানো যায় */
    public function canChange(): bool
    {
        return in_array($this->status, [self::DRAFT, self::SENT], true);
    }

    public function late(): bool
    {
        return in_array($this->status, self::INCOMING, true) && $this->expected_on && $this->expected_on->lt(today());
    }

    public function publicUrl(): string
    {
        return url('/po/'.$this->token);
    }
}
