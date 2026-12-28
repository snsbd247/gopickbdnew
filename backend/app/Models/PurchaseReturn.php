<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** সাপ্লায়ারকে মাল ফেরত (v1.36.0): স্টক বের হয় (supplier_return), পারচেজের বাকি কমে, হিসাবে Supplier payable / Inventory */
class PurchaseReturn extends Model
{
    protected $fillable = ['return_no', 'purchase_id', 'supplier_id', 'warehouse_id', 'return_date', 'amount', 'refund_amount', 'refund_account_id', 'reason', 'created_by'];

    protected $casts = ['return_date' => 'date', 'amount' => 'decimal:2', 'refund_amount' => 'decimal:2'];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class)->withoutGlobalScope('branch');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withoutGlobalScope('branch');
    }

    public function refundAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'refund_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class);
    }

    public static function nextNumber(): string
    {
        $prefix = 'PR-'.\App\Sync\Node::tag().now()->format('ym').'-';
        $last = static::where('return_no', 'like', $prefix.'%')->orderByRaw('length(return_no) desc, return_no desc')->value('return_no');

        return $prefix.str_pad((string) ($last ? (int) substr($last, strlen($prefix)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
