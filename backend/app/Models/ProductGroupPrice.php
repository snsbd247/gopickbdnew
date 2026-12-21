<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** প্রোডাক্ট/ভ্যারিয়েন্টে কোনো গ্রুপের নির্দিষ্ট দাম (v1.37.0) — গ্রুপের নিয়মের আগে খাটে */
class ProductGroupPrice extends Model
{
    protected $fillable = ['product_id', 'product_variant_id', 'vkey', 'customer_group_id', 'price'];

    protected $casts = ['price' => 'decimal:2'];

    protected static function booted(): void
    {
        static::saving(fn (self $p) => $p->vkey = (int) ($p->product_variant_id ?? 0));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }
}
