<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** একটা ফোন নম্বর = একজন কাস্টমার (গেস্ট অর্ডারেও তৈরি হয়) */
class Customer extends Model
{
    protected $fillable = [
        'user_id', 'name', 'phone', 'email', 'whatsapp_status', 'whatsapp_checked_at', 'preferred_locale',
        'is_blocked', 'block_reason', 'last_risk_score', 'last_risk_level',
        'total_orders', 'delivered_orders', 'returned_orders', 'cancelled_orders', 'total_spent', 'notes', 'loyalty_points',
        'dealer_status', 'business_name', 'address', 'bin', 'dealer_note', 'credit_limit', 'dealer_applied_at', 'dealer_approved_at',
    ];

    protected $attributes = [
        'whatsapp_status' => 'unknown',
        'is_blocked' => false,
        'total_orders' => 0,
        'delivered_orders' => 0,
        'returned_orders' => 0,
        'cancelled_orders' => 0,
        'total_spent' => 0,
    ];

    protected $casts = [
        'is_blocked' => 'boolean',
        'loyalty_points' => 'integer',
        'member_tier_fixed' => 'boolean',
        'member_since' => 'date',
        'total_spent' => 'decimal:2',
        'whatsapp_checked_at' => 'datetime',
        'credit_limit' => 'decimal:2',
        'dealer_applied_at' => 'datetime',
        'dealer_approved_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** দোকানের বিক্রির (আর অন্য অর্ডারের) হাতে নেয়া টাকা — কাস্টমার প্রোফাইলের Payment history (v1.36.0) */
    public function orderPayments(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(OrderPayment::class, Order::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(MemberTier::class, 'member_tier_id');
    }

    public function returnRequests(): HasMany
    {
        return $this->hasMany(ReturnRequest::class);
    }
}
