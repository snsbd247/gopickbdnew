<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** সাময়িক রেখে দেয়া কার্ট (পরের কাস্টমারের বিল আগে করতে) */
class PosHold extends Model
{
    protected $fillable = ['pos_terminal_id', 'user_id', 'label', 'cart'];

    protected $casts = ['cart' => 'array'];
}
