<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationLog extends Model
{
    protected $fillable = [
        'order_id', 'customer_id', 'phone', 'channel', 'provider', 'template_key', 'message',
        'status', 'provider_message_id', 'error', 'fallback_of',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
