<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Appointment extends Model
{
    /** status => [নাম, রং] */
    public const STATES = [
        'booked' => ['Not confirmed', 'amber'], 'confirmed' => ['Confirmed', 'blue'], 'arrived' => ['Arrived', 'pink'],
        'done' => ['Done', 'green'], 'no_show' => ['Did not come', 'gray'], 'cancelled' => ['Cancelled', 'red'],
    ];

    /** সময় দখল করে */
    public const HOLDS = ['booked', 'confirmed', 'arrived', 'done'];

    /** এখনো আসা বাকি */
    public const OPEN = ['booked', 'confirmed'];

    protected $fillable = ['token', 'appointment_service_id', 'service_name', 'staff_id', 'customer_id', 'name', 'phone', 'plate', 'starts_at', 'ends_at', 'status', 'source', 'note', 'staff_note', 'repair_job_id', 'reminded_at', 'created_by'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'reminded_at' => 'datetime'];

    protected $attributes = ['status' => 'booked', 'source' => 'staff'];

    protected static function booted(): void
    {
        static::creating(fn (self $a) => $a->token ??= Str::random(12));
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(AppointmentService::class, 'appointment_service_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function repairJob(): BelongsTo
    {
        return $this->belongsTo(RepairJob::class);
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function publicUrl(): string
    {
        return url('/a/'.$this->token);
    }

    public function when(): string
    {
        return $this->starts_at->format('D, j M Y, g:i A');
    }
}
