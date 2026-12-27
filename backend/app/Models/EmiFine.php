<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** দেরি হওয়া একটা কিস্তির জরিমানা */
class EmiFine extends Model
{
    protected $fillable = ['emi_plan_id', 'seq', 'amount', 'status', 'order_id', 'settled_by', 'settled_at'];

    protected $casts = ['amount' => 'float', 'settled_at' => 'datetime'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(EmiPlan::class, 'emi_plan_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScope('branch');
    }
}
