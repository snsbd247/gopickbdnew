<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Social inbox-এর একটা মেসেজ। attachments: [{type, url|media_id, path?, mime?}] */
class SocialMessage extends Model
{
    public const IN = 'in';
    public const OUT = 'out';
    public const NOTE = 'note';     // ভেতরের নোট — কাস্টমারের কাছে যায় না
    public const SYSTEM = 'system';

    protected $guarded = ['id'];

    protected $casts = ['attachments' => 'array', 'sent_at' => 'datetime'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SocialConversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
