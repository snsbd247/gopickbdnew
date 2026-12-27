<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** সম্ভাব্য কাস্টমার (মডিউল crm) */
class Lead extends Model
{
    public const STAGES = ['new' => ['New', 'blue'], 'talked' => ['Talked', 'amber'], 'offer' => ['Offer sent', 'violet'], 'won' => ['Won', 'green'], 'lost' => ['Lost', 'gray']];

    public const OPEN = ['new', 'talked', 'offer'];

    public const SOURCES = ['phone' => 'Phone call', 'facebook' => 'Facebook', 'website' => 'Website', 'whatsapp' => 'WhatsApp', 'visit' => 'Came to the shop', 'referral' => 'Someone sent them', 'ad' => 'Advertisement', 'other' => 'Other'];

    protected $fillable = ['name', 'company', 'phone', 'email', 'address', 'source', 'interest', 'value', 'stage', 'next_call_at', 'reminded_on', 'owner_id', 'customer_id', 'quotation_id', 'lost_reason', 'note', 'closed_at', 'created_by'];

    protected $casts = ['value' => 'float', 'next_call_at' => 'datetime', 'reminded_on' => 'date', 'closed_at' => 'datetime'];

    protected $attributes = ['stage' => 'new', 'source' => 'phone', 'value' => 0];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(LeadNote::class)->orderByDesc('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->stage, self::OPEN, true);
    }
}
