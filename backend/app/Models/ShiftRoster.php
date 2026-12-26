<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এক কর্মীর এক দিনের শিফট (v1.47.0); shift_id null = Off। সারি না থাকলে সাধারণ অফিস সময়। */
class ShiftRoster extends Model
{
    use \App\Models\Concerns\ScopedByEmployee;

    protected $fillable = ['employee_id', 'date', 'shift_id'];

    protected $casts = ['date' => 'date'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
