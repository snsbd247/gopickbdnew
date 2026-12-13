<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use \App\Models\Concerns\ScopedByEmployee;
    public const STATUSES = ['present' => 'Present', 'late' => 'Late', 'half_day' => 'Half day', 'absent' => 'Absent', 'leave' => 'On leave', 'holiday' => 'Holiday'];

    protected $fillable = ['employee_id', 'date', 'check_in', 'check_out', 'status', 'source', 'note'];

    protected $casts = ['date' => 'date'];

    /** DB ডিফল্টের সাথে মিল — নতুন মডেলেও মান থাকে */
    protected $attributes = ['status' => 'present', 'source' => 'manual'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
