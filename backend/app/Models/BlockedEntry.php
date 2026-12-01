<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedEntry extends Model
{
    protected $fillable = ['type', 'value', 'reason', 'blocked_by'];

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    public static function isBlocked(?string $phone, ?string $ip): bool
    {
        return static::query()
            ->where(fn ($q) => $q
                ->when($phone, fn ($w) => $w->orWhere(fn ($x) => $x->where('type', 'phone')->where('value', $phone)))
                ->when($ip, fn ($w) => $w->orWhere(fn ($x) => $x->where('type', 'ip')->where('value', $ip))))
            ->exists();
    }
}
