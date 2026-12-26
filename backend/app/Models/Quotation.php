<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quotation (মডিউল quotations, v1.45.0) — স্টক রিজার্ভ করে না, হিসাবে বসে না */
class Quotation extends Model
{
    public const DRAFT = 'draft';
    public const SENT = 'sent';
    public const ACCEPTED = 'accepted';
    public const REJECTED = 'rejected';
    public const CONVERTED = 'converted';
    public const EXPIRED = 'expired'; // কলামে থাকে না — তারিখ দেখে

    public const STATES = [
        self::DRAFT => ['Draft', 'gray'], self::SENT => ['Sent', 'blue'], self::ACCEPTED => ['Accepted', 'green'],
        self::REJECTED => ['Rejected', 'red'], self::EXPIRED => ['Expired', 'amber'], self::CONVERTED => ['Converted', 'violet'],
    ];

    protected $fillable = ['quote_no', 'token', 'customer_id', 'name', 'phone', 'email', 'address', 'items', 'subtotal', 'discount', 'vat', 'vat_inclusive', 'total',
        'valid_until', 'status', 'terms', 'note', 'sent_at', 'answered_at', 'order_id', 'created_by'];

    protected $casts = ['items' => 'array', 'subtotal' => 'float', 'discount' => 'float', 'vat' => 'float', 'vat_inclusive' => 'boolean', 'total' => 'float',
        'valid_until' => 'date', 'sent_at' => 'datetime', 'answered_at' => 'datetime'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScope('branch');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function state(): string
    {
        return in_array($this->status, [self::DRAFT, self::SENT], true) && $this->valid_until && $this->valid_until->lt(today()) ? self::EXPIRED : $this->status;
    }

    /** বিক্রি হয়ে গেলে আর বদলানো যায় না */
    public function isOpen(): bool
    {
        return $this->status !== self::CONVERTED;
    }

    public function publicUrl(): string
    {
        return url('/q/'.$this->token);
    }
}
