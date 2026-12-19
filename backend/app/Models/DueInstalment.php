<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** বাকি বিলের একটা কিস্তি (Due book) — শোধের অবস্থা `App\Services\Due\DueBook::plan()` হিসাব করে */
class DueInstalment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['due_date' => 'date', 'amount' => 'decimal:2', 'base_paid' => 'decimal:2'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
