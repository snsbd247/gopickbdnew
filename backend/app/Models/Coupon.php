<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = [
        'code', 'type', 'value', 'min_order', 'max_discount', 'usage_limit', 'per_customer_limit',
        'used_count', 'starts_at', 'ends_at', 'is_active',
    ];

    protected $attributes = ['used_count' => 0, 'is_active' => true, 'min_order' => 0];

    protected $casts = [
        'value' => 'decimal:2',
        'min_order' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function setCodeAttribute(string $value): void
    {
        $this->attributes['code'] = mb_strtoupper(trim($value));
    }

    public function discountFor(float $subtotal): float
    {
        $d = $this->type === 'percent'
            ? $subtotal * (float) $this->value / 100
            : (float) $this->value;

        if ($this->max_discount !== null && (float) $this->max_discount > 0) {
            $d = min($d, (float) $this->max_discount);
        }

        return round(min($d, $subtotal), 2);
    }

    public function orders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Order::class);
    }
}
