<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** বেতন বদলের ইতিহাস (v1.47.0): কর্মীর বেতনের ঘর বদলালে Employee মডেল নিজে লেখে */
class SalaryChange extends Model
{
    use \App\Models\Concerns\ScopedByEmployee;

    protected $fillable = ['employee_id', 'changed_on', 'old_basic', 'new_basic', 'old_gross', 'new_gross', 'reason', 'created_by'];

    protected $casts = ['changed_on' => 'date', 'old_basic' => 'decimal:2', 'new_basic' => 'decimal:2', 'old_gross' => 'decimal:2', 'new_gross' => 'decimal:2'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function diff(): float
    {
        return round((float) $this->new_gross - (float) $this->old_gross, 2);
    }

    public function percent(): ?float
    {
        return (float) $this->old_gross > 0 ? round($this->diff() / (float) $this->old_gross * 100, 1) : null;
    }
}
