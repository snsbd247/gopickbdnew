<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    use \App\Models\Concerns\BelongsToBranch;

    /** গুদামের শাখা (Multi-branch) */
    public function branchForNew(): ?int
    {
        return $this->warehouse_id ? \App\Models\Warehouse::withoutGlobalScope('branch')->whereKey($this->warehouse_id)->value('branch_id') : null;
    }
    public const DRAFT = 'draft';
    public const ORDERED = 'ordered';
    public const RECEIVED = 'received';
    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::DRAFT => 'Draft', self::ORDERED => 'Ordered', self::RECEIVED => 'Received', self::CANCELLED => 'Cancelled'];

    protected $fillable = [
        'branch_id', 'purchase_no', 'supplier_id', 'warehouse_id', 'purchase_date', 'status', 'subtotal', 'other_cost', 'total', 'paid',
        'supplier_invoice', 'vat_amount',
        'note', 'received_at', 'received_by', 'created_by',
    ];

    protected $casts = [
        'purchase_date' => 'date', 'received_at' => 'datetime',
        'subtotal' => 'decimal:2', 'other_cost' => 'decimal:2', 'vat_amount' => 'decimal:2', 'total' => 'decimal:2', 'paid' => 'decimal:2',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** সাপ্লায়ার পেমেন্ট (ফেজ ১০) */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function due(): float
    {
        return max(0, (float) $this->total - (float) $this->paid);
    }

    public static function nextNumber(): string
    {
        $prefix = 'PO-'.\App\Sync\Node::tag().now()->format('ym').'-';
        $last = static::withoutGlobalScope('branch')->where('purchase_no', 'like', $prefix.'%')->orderByDesc('purchase_no')->value('purchase_no');

        return $prefix.str_pad((string) ($last ? (int) substr($last, -4) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
