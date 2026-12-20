<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Helpdesk টিকিট (মডিউল helpdesk) — `App\Services\Helpdesk\Helpdesk` */
class Ticket extends Model
{
    public const OPEN = 'open';        // স্টাফের উত্তরের অপেক্ষায়
    public const PENDING = 'pending';  // কাস্টমারের উত্তরের অপেক্ষায়
    public const SOLVED = 'solved';
    public const CLOSED = 'closed';

    public const STATUSES = [self::OPEN => 'Open', self::PENDING => 'Waiting for customer', self::SOLVED => 'Solved', self::CLOSED => 'Closed'];

    public const CATEGORIES = ['order' => 'Order', 'delivery' => 'Delivery', 'product' => 'Product', 'return' => 'Return / exchange', 'payment' => 'Payment / refund', 'other' => 'Other'];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'];

    protected $guarded = ['id'];

    protected $casts = ['first_response_at' => 'datetime', 'solved_at' => 'datetime', 'last_message_at' => 'datetime'];

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function isClosedForCustomer(): bool
    {
        return $this->status === self::CLOSED;
    }
}
