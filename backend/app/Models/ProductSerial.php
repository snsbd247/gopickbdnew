<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * একটা পিস (সিরিয়াল নম্বর) — মডিউল serials (v1.33.0)।
 * অবস্থা: in_stock → sold → (claim / at_supplier / damaged / lost / replaced) ; বাতিল/ফেরত হলে আবার in_stock।
 */
class ProductSerial extends Model
{
    use \App\Models\Concerns\ScopedByWarehouse;

    public const IN_STOCK = 'in_stock';
    public const IN_TRANSIT = 'in_transit';
    public const SOLD = 'sold';
    public const CLAIM = 'claim';
    public const AT_SUPPLIER = 'at_supplier';
    public const DAMAGED = 'damaged';
    public const LOST = 'lost';
    public const REPLACED = 'replaced';
    public const RETURNED_SUPPLIER = 'returned_supplier'; // সাপ্লায়ারকে ফেরত (Purchase return, v1.36.0)

    public const STATUSES = [
        self::IN_STOCK => 'In stock',
        self::IN_TRANSIT => 'On the way (transfer)',
        self::SOLD => 'Sold',
        self::CLAIM => 'In warranty claim',
        self::AT_SUPPLIER => 'Sent to supplier',
        self::DAMAGED => 'Damaged',
        self::LOST => 'Lost / missing',
        self::REPLACED => 'Replaced (old unit)',
        self::RETURNED_SUPPLIER => 'Returned to supplier',
    ];

    public const TONES = [
        self::IN_STOCK => 'green', self::IN_TRANSIT => 'blue', self::SOLD => 'purple', self::CLAIM => 'amber',
        self::AT_SUPPLIER => 'amber', self::DAMAGED => 'red', self::LOST => 'red', self::REPLACED => 'gray', self::RETURNED_SUPPLIER => 'gray',
    ];

    protected $fillable = [
        'product_id', 'product_variant_id', 'serial', 'warehouse_id', 'status', 'purchase_id', 'supplier_id', 'unit_cost',
        'supplier_warranty_until', 'order_id', 'order_item_id', 'customer_id', 'sold_at', 'warranty_months',
        'warranty_starts', 'warranty_until', 'generated', 'note',
    ];

    protected $casts = [
        'unit_cost' => 'decimal:2', 'supplier_warranty_until' => 'date', 'sold_at' => 'datetime',
        'warranty_starts' => 'date', 'warranty_until' => 'date', 'generated' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withoutGlobalScope('branch');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class)->withoutGlobalScope('branch');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScope('branch');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(SerialEvent::class)->latest('id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(WarrantyClaim::class);
    }

    /** ওয়ারেন্টির অবস্থা: [লেবেল, রং, বাকি দিন|null] */
    public function warrantyState(): array
    {
        if (! $this->warranty_months) {
            return ['No warranty', 'gray', null];
        }
        if (! $this->warranty_until) {
            return $this->status === self::SOLD ? ['Starts on delivery', 'blue', null] : [$this->warranty_months.' months', 'gray', null];
        }
        $days = (int) now()->startOfDay()->diffInDays($this->warranty_until, false);

        return $days < 0 ? ['Expired '.$this->warranty_until->format('j M Y'), 'red', $days]
            : ['Till '.$this->warranty_until->format('j M Y').' ('.$days.' days left)', $days <= 30 ? 'amber' : 'green', $days];
    }

    public function inWarranty(): bool
    {
        return $this->warranty_until !== null && $this->warranty_until->endOfDay()->isFuture();
    }

    public function label(): string
    {
        $v = $this->variant ? ' ('.collect($this->variant->options)->filter()->implode(' / ').')' : '';

        return ($this->product?->name ?? 'Product').$v;
    }
}
