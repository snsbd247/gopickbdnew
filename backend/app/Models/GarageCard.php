<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** জব কার্ডের গাড়ির অংশ (repair_jobs-এর সাথে ১:১) */
class GarageCard extends Model
{
    protected $fillable = ['repair_job_id', 'vehicle_id', 'contract_id', 'km_in', 'fuel', 'items', 'checked_in_at', 'checked_in_by', 'inspection', 'bay', 'comeback_of',
        'final_check', 'final_checked_at', 'final_checked_by', 'gate_pass_no', 'gate_out_at', 'gate_out_by', 'gate_note'];

    protected $casts = ['km_in' => 'integer', 'fuel' => 'integer', 'items' => 'array', 'final_check' => 'array', 'checked_in_at' => 'datetime', 'final_checked_at' => 'datetime', 'gate_out_at' => 'datetime'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(RepairJob::class, 'repair_job_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** কোম্পানির মাসিক বিলে যাবে */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function comebackOf(): BelongsTo
    {
        return $this->belongsTo(RepairJob::class, 'comeback_of');
    }

    public function gateBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gate_out_by');
    }

    /** "5/8 tank" */
    public function fuelLabel(): ?string
    {
        return $this->fuel === null ? null : match ($this->fuel) {
            0 => 'Empty', 4 => 'Half', 8 => 'Full', default => $this->fuel.'/8',
        };
    }
}
