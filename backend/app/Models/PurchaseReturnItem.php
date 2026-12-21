<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReturnItem extends Model
{
    protected $fillable = ['purchase_return_id', 'purchase_item_id', 'product_id', 'product_variant_id', 'description', 'qty', 'unit_cost', 'line_total', 'serials'];

    protected $casts = ['qty' => 'float', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2', 'serials' => 'array'];

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }
}
