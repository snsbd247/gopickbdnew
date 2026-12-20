<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ওয়ারেন্টি ক্লেইম (মডিউল serials, v1.33.0) */
class WarrantyClaim extends Model
{
    public const RECEIVED = 'received';
    public const CHECKING = 'checking';
    public const AT_SUPPLIER = 'at_supplier';
    public const READY = 'ready';
    public const DELIVERED = 'delivered';
    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::RECEIVED => 'Received',
        self::CHECKING => 'Checking',
        self::AT_SUPPLIER => 'Sent to supplier / service',
        self::READY => 'Ready for customer',
        self::DELIVERED => 'Given back to customer',
        self::CANCELLED => 'Cancelled',
    ];

    public const TONES = [self::RECEIVED => 'blue', self::CHECKING => 'amber', self::AT_SUPPLIER => 'purple', self::READY => 'green', self::DELIVERED => 'gray', self::CANCELLED => 'red'];

    public const OPEN = [self::RECEIVED, self::CHECKING, self::AT_SUPPLIER, self::READY];

    public const RESOLUTIONS = ['repaired' => 'Repaired', 'replaced' => 'Replaced with a new unit', 'rejected' => 'Rejected (not covered)'];

    protected $fillable = [
        'claim_no', 'product_serial_id', 'order_id', 'order_item_id', 'product_id', 'customer_id', 'name', 'phone', 'problem', 'photos',
        'status', 'in_warranty', 'resolution', 'replacement_serial_id', 'supplier_id', 'sent_to_supplier_at', 'back_from_supplier_at',
        'charge', 'charge_paid', 'charge_method', 'ready_at', 'closed_at', 'staff_note', 'created_by',
    ];

    protected $casts = [
        'photos' => 'array', 'in_warranty' => 'boolean', 'charge' => 'decimal:2', 'charge_paid' => 'boolean',
        'sent_to_supplier_at' => 'datetime', 'back_from_supplier_at' => 'datetime', 'ready_at' => 'datetime', 'closed_at' => 'datetime',
    ];

    public static function nextNumber(): string
    {
        $last = (int) static::query()->max('id');

        return 'WC-'.str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
    }

    public function serial(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }

    public function replacement(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class, 'replacement_serial_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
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

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
