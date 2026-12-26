<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    /** "2" বা "1.25 kg" (plan.md §১৪.ঙ-ক) */
    public function qtyLabel(): string
    {
        return \App\Support\Qty::label($this->qty, $this->unit);
    }

    protected $fillable = [
        'order_id', 'product_id', 'product_variant_id', 'offer_id', 'is_gift', 'vendor_id', 'product_name', 'variant_label', 'sku',
        'unit_price', 'unit_cost', 'qty', 'unit', 'line_total',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
        'qty' => 'float',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
