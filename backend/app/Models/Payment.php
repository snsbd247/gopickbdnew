<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const INITIATED = 'initiated';
    public const COMPLETED = 'completed';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    public const REFUNDED = 'refunded';

    /** আর বদলায় না: টাকা জমা বা ফেরত হয়ে গেছে (গেটওয়ে আবার খবর দিলেও) */
    public const SETTLED = [self::COMPLETED, self::REFUNDED];

    protected $fillable = [
        'order_id', 'method', 'purpose', 'amount', 'gateway_payment_id', 'trx_id', 'payer_reference',
        'status', 'refund_trx_id', 'refunded_by', 'raw',
    ];

    protected $casts = ['amount' => 'decimal:2', 'raw' => 'array'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
