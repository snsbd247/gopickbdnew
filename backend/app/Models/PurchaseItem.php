<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['purchase_id', 'product_id', 'product_variant_id', 'description', 'qty', 'unit_cost', 'line_total', 'batch_no', 'expiry_date', 'serials', 'auto_serial'];

    protected $casts = ['qty' => 'float', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2', 'expiry_date' => 'date', 'auto_serial' => 'boolean'];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
