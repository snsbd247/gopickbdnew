<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** স্টাফকে দেয়া কাজ (v1.43.0): To do → In progress → Done / Cancelled, প্রতিটা বদল ইতিহাসে */
class StaffTask extends Model
{
    use \App\Models\Concerns\ScopedByEmployee;

    public const STATUSES = ['todo' => 'To do', 'in_progress' => 'In progress', 'done' => 'Done', 'cancelled' => 'Cancelled'];
    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'];
    public const OPEN = ['todo', 'in_progress'];

    protected $fillable = ['title', 'description', 'employee_id', 'assigned_by', 'priority', 'status', 'due_date', 'completed_at', 'attachments'];

    protected $casts = ['due_date' => 'date', 'completed_at' => 'datetime', 'attachments' => 'array'];

    protected $attributes = ['priority' => 'normal', 'status' => 'todo'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(StaffTaskEvent::class)->orderBy('id');
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, self::OPEN, true) && $this->due_date && $this->due_date->lt(today());
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN);
    }

    public function scopeOverdue(Builder $q): Builder
    {
        return $q->open()->whereNotNull('due_date')->whereDate('due_date', '<', today());
    }

    public static function tone(string $status): string
    {
        return ['todo' => 'gray', 'in_progress' => 'blue', 'done' => 'green', 'cancelled' => 'red'][$status] ?? 'gray';
    }

    public static function priorityTone(string $p): string
    {
        return ['low' => 'gray', 'normal' => 'blue', 'high' => 'red'][$p] ?? 'gray';
    }
}
