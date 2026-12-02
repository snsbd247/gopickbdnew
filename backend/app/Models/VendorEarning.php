<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ভেন্ডরের আয়ের লাইন (ফেজ ১৫): বিক্রি (+) বা রিটার্ন (−); সেটেলমেন্টে ওয়ালেটে যায় */
class VendorEarning extends Model
{
    public const SOURCES = ['product' => 'Product', 'category' => 'Category', 'vendor' => 'Vendor', 'default' => 'Default'];

    protected $fillable = [
        'vendor_id', 'order_id', 'order_item_id', 'type', 'qty', 'sale_amount', 'commission_type', 'commission_rate',
        'commission_source', 'commission', 'earning', 'status', 'settled_at', 'wallet_transaction_id',
    ];

    protected $casts = [
        'sale_amount' => 'decimal:2', 'commission_rate' => 'decimal:2', 'commission' => 'decimal:2', 'earning' => 'decimal:2',
        'settled_at' => 'datetime', 'qty' => 'integer',
    ];

    protected $attributes = ['status' => 'pending'];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function rateLabel(): string
    {
        return $this->commission_type === 'fixed' ? '৳'.rtrim(rtrim((string) $this->commission_rate, '0'), '.').'/unit' : rtrim(rtrim((string) $this->commission_rate, '0'), '.').'%';
    }
}
