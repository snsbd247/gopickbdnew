<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketMessage extends Model
{
    public const CUSTOMER = 'customer';
    public const STAFF = 'staff';
    public const NOTE = 'note';     // ভেতরের নোট — কাস্টমার কখনো দেখে না
    public const SYSTEM = 'system';

    protected $guarded = ['id'];

    protected $casts = ['sms_sent' => 'boolean'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
