<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** দুই ধাপের লগইনের গোপন কোড (একজনের একটা) — App\Services\Security\TwoFactor */
class TwoFactorSecret extends Model
{
    protected $fillable = ['user_id', 'secret', 'recovery', 'last_step', 'confirmed_at'];

    protected $hidden = ['secret', 'recovery'];

    protected $casts = ['secret' => 'encrypted', 'recovery' => 'encrypted:array', 'last_step' => 'integer', 'confirmed_at' => 'datetime'];
}
