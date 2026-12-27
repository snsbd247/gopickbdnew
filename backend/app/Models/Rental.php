<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** একটা ভাড়া: বুকিং → দেয়া → ফেরত */
class Rental extends Model
{
    public const STATES = ['booked' => ['Booked', 'blue'], 'out' => ['With customer', 'violet'], 'returned' => ['Returned', 'green'], 'cancelled' => ['Cancelled', 'gray']];

    public const UNITS = ['day' => 'By day', 'hour' => 'By hour'];

    protected $fillable = ['rental_no', 'customer_id', 'starts_at', 'ends_at', 'unit', 'units', 'status', 'discount', 'amount', 'deposit', 'deposit_paid', 'deposit_method', 'deposit_back', 'order_id', 'extra_order_id', 'note', 'out_at', 'returned_at', 'reminded', 'created_by'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'out_at' => 'datetime', 'returned_at' => 'datetime', 'units' => 'integer', 'discount' => 'float', 'amount' => 'float', 'deposit' => 'float', 'deposit_paid' => 'float', 'deposit_back' => 'float', 'reminded' => 'boolean'];

    protected $attributes = ['status' => 'booked', 'unit' => 'day', 'discount' => 0, 'deposit' => 0, 'deposit_paid' => 0];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RentalLine::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScope('branch');
    }

    public function extraOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'extra_order_id')->withoutGlobalScope('branch');
    }

    public function isLate(): bool
    {
        return $this->status === 'out' && $this->ends_at->isPast();
    }

    public function length(): string
    {
        return $this->units.' '.$this->unit.($this->units === 1 ? '' : 's');
    }

    /** দুই বিলে মোট বাকি */
    public function due(): float
    {
        return round(collect([$this->order, $this->extraOrder])->filter(fn ($o) => $o?->status === Order::DELIVERED)->sum(fn ($o) => max(0, $o->posDue())), 2);
    }
}
