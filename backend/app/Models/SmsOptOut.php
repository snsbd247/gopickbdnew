<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** যারা অফারের SMS চায় না (অর্ডার, OTP, বাকির SMS এর মধ্যে পড়ে না) */
class SmsOptOut extends Model
{
    protected $fillable = ['phone', 'source', 'note', 'created_by'];
}
