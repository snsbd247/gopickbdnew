<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends Model
{
    use \App\Models\Concerns\ScopedByEmployee;
    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    protected $fillable = ['employee_id', 'leave_type_id', 'from_date', 'to_date', 'days', 'reason', 'status', 'decided_by', 'decided_at'];

    protected $casts = ['from_date' => 'date', 'to_date' => 'date', 'days' => 'decimal:1', 'decided_at' => 'datetime'];

    /** DB ডিফল্টের সাথে মিল — নতুন মডেলেও মান থাকে */
    protected $attributes = ['status' => 'pending'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
