<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** মেশিনের প্রতিটা পাঞ্চ (আঙুল/কার্ড/মুখ) — যেমন এসেছে তেমন; দিনের হাজিরা এখান থেকে হিসাব হয় */
class AttendancePunch extends Model
{
    protected $fillable = ['attendance_device_id', 'device_user_id', 'punched_at', 'punch_state', 'verify_type', 'employee_id', 'source'];

    protected $casts = ['punched_at' => 'datetime'];

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
