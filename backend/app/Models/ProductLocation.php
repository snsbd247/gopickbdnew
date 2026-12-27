<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** কোন পণ্য কোন তাকে (মডিউল locations) */
class ProductLocation extends Model
{
    protected $fillable = ['stock_location_id', 'product_id', 'product_variant_id', 'vkey', 'is_main'];

    protected $casts = ['is_main' => 'boolean'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withoutGlobalScope('branch');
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
