<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** একটা push বার্তা — service worker push পেলে এখান থেকে লেখা আনে (payload ছাড়া push) */
class PushMessage extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['delivered_at' => 'datetime', 'created_at' => 'datetime'];
}
