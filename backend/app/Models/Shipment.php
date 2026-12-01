<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shipment extends Model
{
    public const COURIERS = ['pathao' => 'Pathao', 'steadfast' => 'Steadfast', 'manual' => 'Other (manual)'];

    protected $fillable = [
        'order_id', 'courier', 'courier_name', 'consignment_id', 'tracking_code', 'tracking_url', 'cod_amount',
        'delivery_fee', 'courier_status', 'is_final', 'sent_by', 'sent_at', 'last_synced_at',
        'cod_settled', 'cod_settled_at', 'settlement_ref',
    ];

    protected $casts = [
        'cod_amount' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'is_final' => 'boolean',
        'cod_settled' => 'boolean',
        'sent_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'cod_settled_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function courierLabel(): string
    {
        return $this->courier === 'manual' ? ($this->courier_name ?: 'Courier') : (self::COURIERS[$this->courier] ?? $this->courier);
    }
}
