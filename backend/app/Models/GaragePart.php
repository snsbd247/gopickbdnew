<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এস্টিমেটের পার্টস। repair_part_id থাকলে স্টক থেকে নেয়া হয়ে গেছে। */
class GaragePart extends Model
{
    protected $fillable = ['repair_job_id', 'product_id', 'product_variant_id', 'name', 'qty', 'unit', 'unit_price', 'repair_part_id', 'created_by'];

    protected $casts = ['qty' => 'float', 'unit_price' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function total(): float
    {
        return round($this->qty * $this->unit_price, 2);
    }
}
