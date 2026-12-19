<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** অটো কলের একটা চেষ্টা (plan.md §৯.ক) */
class AutoCall extends Model
{
    public const QUEUED = 'queued';
    public const CALLING = 'calling';
    public const DONE = 'done';
    public const SKIPPED = 'skipped';
    public const FAILED = 'failed';

    /** ফল => [লেবেল, রঙের ধরন] */
    public const OUTCOMES = [
        'confirmed' => ['Confirmed by call', 'ok'],
        'cancel' => ['Wants to cancel', 'bad'],
        'callback' => ['Wants a call back', 'warn'],
        'no_answer' => ['No answer', 'warn'],
        'busy' => ['Busy', 'warn'],
        'failed' => ['Call failed', 'bad'],
    ];

    protected $guarded = ['id'];

    protected $casts = ['scheduled_at' => 'datetime', 'called_at' => 'datetime', 'finished_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** তালিকা/অর্ডার পাতার ছোট লেখা আর রং */
    public function badge(): array
    {
        return match ($this->status) {
            self::QUEUED => [$this->attempt > 1 ? 'Calls again '.$this->scheduled_at?->format('h:i A') : 'Auto call '.$this->scheduled_at?->format('h:i A'), 'info'],
            self::CALLING => ['Calling…', 'info'],
            self::SKIPPED => ['Auto call skipped', 'muted'],
            default => self::OUTCOMES[$this->outcome] ?? ['Call failed', 'bad'],
        };
    }
}
