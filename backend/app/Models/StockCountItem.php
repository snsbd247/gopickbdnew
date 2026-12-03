<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCountItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['stock_count_id', 'product_id', 'product_variant_id', 'system_qty', 'counted_qty'];

    protected $casts = ['system_qty' => 'float', 'counted_qty' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function difference(): ?float
    {
        return $this->counted_qty === null ? null : \App\Support\Qty::of($this->counted_qty - $this->system_qty);
    }
}
