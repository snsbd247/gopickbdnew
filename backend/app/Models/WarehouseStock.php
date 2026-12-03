<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এক গুদামে একটা পণ্য/ভ্যারিয়েন্টের পরিমাণ (ফেজ ১১) */
class WarehouseStock extends Model
{
    protected $fillable = ['warehouse_id', 'product_id', 'product_variant_id', 'vkey', 'qty'];

    protected $casts = ['qty' => 'float'];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
