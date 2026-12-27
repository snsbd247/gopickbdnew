<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** নিয়মিত রোগীর একটা ওষুধ: রোজ কয়টা, কবে শেষ হবে (মডিউল pharmacy) */
class Refill extends Model
{
    protected $fillable = ['customer_id', 'product_id', 'per_day', 'runs_out_on', 'remind', 'reminded_for', 'created_by'];

    protected $casts = ['per_day' => 'float', 'runs_out_on' => 'date', 'reminded_for' => 'date', 'remind' => 'boolean'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
