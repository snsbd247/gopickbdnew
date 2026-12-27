<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ব্যাচ আর মেয়াদ (কসমেটিকস ইত্যাদি; প্রোডাক্টে "Track batches" চালু থাকলে) — ফেজ ১১ */
class ProductBatch extends Model
{
    use \App\Models\Concerns\ScopedByWarehouse;
    protected $fillable = ['product_id', 'product_variant_id', 'warehouse_id', 'batch_no', 'expiry_date', 'qty_received', 'qty_left', 'unit_cost', 'mrp', 'purchase_id'];

    protected $casts = ['qty_received' => 'float', 'qty_left' => 'float', 'expiry_date' => 'date', 'unit_cost' => 'decimal:2', 'mrp' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class)->withoutGlobalScope('branch');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
