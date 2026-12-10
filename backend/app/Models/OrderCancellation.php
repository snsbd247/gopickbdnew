<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** কাস্টমার নিজে বাতিল করা অর্ডার — কারণ, আর পরে যোগাযোগের লগ (অ্যাডমিন: Cancellations) */
class OrderCancellation extends Model
{
    /** কারণের key; লেবেল lang/{en,bn}/cancel.php-তে */
    public const REASONS = ['changed_mind', 'ordered_by_mistake', 'better_price', 'delivery_time', 'change_order', 'other'];

    public const FOLLOW_UP = ['new' => 'New', 'contacted' => 'Contacted', 'recovered' => 'Ordered again', 'closed' => 'Closed'];

    public const METHODS = ['call' => 'Call', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

    protected $guarded = ['id'];

    protected $casts = ['contacts' => 'array', 'last_contacted_at' => 'datetime', 'seen_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reasonLabel(?string $locale = 'en'): string
    {
        return __('cancel.reasons.'.$this->reason, [], $locale);
    }
}
