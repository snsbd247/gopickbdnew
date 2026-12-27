<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** পাঠানো রিমাইন্ডার — একই গাড়ি, একই কারণ, একই তারিখে একবারই */
class VehicleReminder extends Model
{
    public $timestamps = false;

    protected $fillable = ['vehicle_id', 'kind', 'due_on', 'sent_at'];

    protected $casts = ['due_on' => 'date', 'sent_at' => 'datetime'];
}
