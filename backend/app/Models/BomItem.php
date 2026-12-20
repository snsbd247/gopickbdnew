<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** পণ্যের রেসিপির (BOM) একটা কাঁচামাল — ১টা পণ্য বানাতে কতটুকু লাগে */
class BomItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['qty' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'material_id')->withTrashed();
    }

    public function materialVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'material_variant_id');
    }
}
