<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এস্টিমেট আর কাস্টমারের উত্তর; lines = {key: {name, qty, amount}} (App\Services\Garage\Garage::lines) */
class GarageApproval extends Model
{
    public const VIA = ['link' => 'SMS link', 'phone' => 'Phone call', 'counter' => 'At the garage'];

    protected $fillable = ['repair_job_id', 'lines', 'total', 'status', 'via', 'answered_name', 'note', 'answered_at', 'ip', 'created_by'];

    protected $casts = ['lines' => 'array', 'total' => 'float', 'answered_at' => 'datetime'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
