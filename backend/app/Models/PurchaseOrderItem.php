<?php

namespace App\Models;

use App\Support\Qty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['purchase_order_id', 'product_id', 'product_variant_id', 'description', 'qty', 'received_qty', 'unit_cost'];

    protected $casts = ['qty' => 'float', 'received_qty' => 'float', 'unit_cost' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function left(): float
    {
        return max(0, Qty::of($this->qty - $this->received_qty));
    }
}
