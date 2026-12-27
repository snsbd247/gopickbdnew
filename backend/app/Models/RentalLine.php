<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['rental_id', 'rental_item_id', 'name', 'qty', 'price'];

    protected $casts = ['qty' => 'integer', 'price' => 'float'];

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(RentalItem::class, 'rental_item_id');
    }
}
