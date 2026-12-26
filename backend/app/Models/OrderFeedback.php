<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ডেলিভারির পর কাস্টমারের রেটিং (মডিউল feedback, v1.45.0) */
class OrderFeedback extends Model
{
    protected $table = 'order_feedback';

    protected $fillable = ['order_id', 'customer_id', 'phone', 'token', 'rating', 'comment', 'sent_at', 'answered_at', 'ticket_id'];

    protected $casts = ['rating' => 'integer', 'sent_at' => 'datetime', 'answered_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScope('branch');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
