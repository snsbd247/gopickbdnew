<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** ওয়ালেট (ফেজ ১৩) — ব্যালেন্স সরাসরি বদলানো যায় না, শুধু WalletService-এর লেনদেনে */
class Wallet extends Model
{
    protected $fillable = ['owner_type', 'owner_id', 'balance', 'is_active'];

    protected $casts = ['balance' => 'decimal:2', 'is_active' => 'boolean'];

    protected $attributes = ['balance' => 0, 'is_active' => true];

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }
}
