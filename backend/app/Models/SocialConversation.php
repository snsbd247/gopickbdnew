<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Social inbox-এর একটা কথোপকথন (মডিউল social_inbox) — `App\Services\Social\SocialInbox` */
class SocialConversation extends Model
{
    public const MESSENGER = 'messenger';
    public const INSTAGRAM = 'instagram';
    public const WHATSAPP = 'whatsapp';

    public const CHANNELS = [self::MESSENGER => 'Messenger', self::INSTAGRAM => 'Instagram', self::WHATSAPP => 'WhatsApp'];

    public const OPEN = 'open';
    public const DONE = 'done';

    protected $guarded = ['id'];

    protected $casts = ['last_message_at' => 'datetime', 'last_inbound_at' => 'datetime', 'unread' => 'integer'];

    public function messages(): HasMany
    {
        return $this->hasMany(SocialMessage::class, 'conversation_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function title(): string
    {
        return $this->name ?: ($this->phone ?: self::CHANNELS[$this->channel].' user');
    }
}
