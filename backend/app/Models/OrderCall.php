<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** কনফার্মেশন কলের লগ */
class OrderCall extends Model
{
    public const UPDATED_AT = null;

    public const RESULTS = [
        'confirmed' => 'Confirmed',
        'no_answer' => 'No answer',
        'busy' => 'Busy / call later',
        'callback' => 'Asked to call back',
        'wrong_number' => 'Wrong number',
        'cancelled' => 'Customer cancelled',
    ];

    protected $fillable = ['order_id', 'staff_id', 'result', 'note', 'callback_at'];

    protected $casts = ['callback_at' => 'datetime', 'created_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }
}
