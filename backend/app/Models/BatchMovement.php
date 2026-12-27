<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ব্যাচের একটা নড়াচড়া (plan.md §১৪.ঠ-৩) — শুধু যোগ হয়, বদলায় না */
class BatchMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['product_batch_id', 'stock_movement_id', 'qty', 'note', 'created_by'];

    protected $casts = ['qty' => 'float', 'created_at' => 'datetime'];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id')->withoutGlobalScopes();
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id')->withoutGlobalScopes();
    }
}
