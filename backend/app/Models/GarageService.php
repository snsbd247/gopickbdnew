<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** গ্যারেজের কাজের তালিকা: নাম, ডিফল্ট মজুরি, মিস্ত্রির কমিশনের হার (খালি = সেটিং) */
class GarageService extends Model
{
    protected $fillable = ['name', 'price', 'commission_percent', 'is_active'];

    protected $casts = ['price' => 'float', 'commission_percent' => 'float', 'is_active' => 'boolean'];
}
