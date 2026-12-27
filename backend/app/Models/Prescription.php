<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** প্রেসক্রিপশন: কোন বিলে, কোন ডাক্তার, কোন রোগী (মডিউল pharmacy)। ছবি private storage-এ। */
class Prescription extends Model
{
    protected $fillable = ['order_id', 'customer_id', 'doctor', 'patient', 'patient_age', 'photo', 'note', 'created_by'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
