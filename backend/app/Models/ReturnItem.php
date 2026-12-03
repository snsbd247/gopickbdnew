<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnItem extends Model
{
    public $timestamps = false;

    public const CONDITIONS = [
        'pending' => 'Not checked', 'restock' => 'Good — back to stock', 'damaged' => 'Damaged — write off',
        'repair' => 'Send for repair', 'supplier' => 'Return to supplier',
    ];

    protected $fillable = ['return_request_id', 'order_item_id', 'product_id', 'product_variant_id', 'product_name', 'qty', 'unit_price', 'unit_cost', 'condition'];

    protected $casts = ['qty' => 'float', 'unit_price' => 'decimal:2', 'unit_cost' => 'decimal:2'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class, 'return_request_id');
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
