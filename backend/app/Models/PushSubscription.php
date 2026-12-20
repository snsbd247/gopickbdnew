<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** একটা ফোন/ব্রাউজারের push অনুমতি (Customer app / PWA) */
class PushSubscription extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['endpoint', 'p256dh', 'auth'];

    protected $casts = ['last_push_at' => 'datetime'];

    public function messages(): HasMany
    {
        return $this->hasMany(PushMessage::class);
    }
}
