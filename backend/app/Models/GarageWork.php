<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** জব কার্ডের একটা কাজ (মজুরি, মিস্ত্রি, অবস্থা; বাইরে করালে সাপ্লায়ার আর খরচ) */
class GarageWork extends Model
{
    public const STATES = ['todo' => ['To do', 'gray'], 'doing' => ['Working', 'violet'], 'done' => ['Done', 'green']];

    protected $fillable = ['repair_job_id', 'garage_service_id', 'name', 'price', 'mechanic_id', 'status', 'started_at', 'done_at', 'note', 'commission_percent', 'supplier_id', 'outside_cost', 'purchase_id', 'created_by'];

    protected $casts = ['price' => 'float', 'commission_percent' => 'float', 'outside_cost' => 'float', 'started_at' => 'datetime', 'done_at' => 'datetime'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(RepairJob::class, 'repair_job_id');
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mechanic_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(GarageService::class, 'garage_service_id');
    }
}
