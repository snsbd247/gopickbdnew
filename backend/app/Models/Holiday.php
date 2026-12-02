<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** সরকারি/অফিসের ছুটির দিন (ফেজ ১৪) — কাজের দিন থেকে বাদ */
class Holiday extends Model
{
    public $timestamps = false;

    protected $fillable = ['date', 'name'];

    protected $casts = ['date' => 'date'];
}
