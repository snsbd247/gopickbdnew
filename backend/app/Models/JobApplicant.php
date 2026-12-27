<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** চাকরির আবেদন; CV `local` ডিস্কে (পাবলিক নয়) */
class JobApplicant extends Model
{
    public const STAGES = ['new' => ['New', 'blue'], 'short' => ['Shortlisted', 'violet'], 'interview' => ['Interview', 'amber'], 'selected' => ['Selected', 'green'], 'hired' => ['Hired', 'green'], 'rejected' => ['Rejected', 'gray']];

    protected $fillable = ['job_post_id', 'name', 'phone', 'email', 'address', 'experience', 'expected_salary', 'about', 'cv', 'stage', 'interview_at', 'interview_place', 'staff_note', 'rating', 'employee_id'];

    protected $casts = ['expected_salary' => 'float', 'interview_at' => 'datetime', 'rating' => 'integer'];

    protected $attributes = ['stage' => 'new'];

    protected static function booted(): void
    {
        static::deleted(fn (JobApplicant $a) => $a->cv ? Storage::disk('local')->delete($a->cv) : null);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(JobPost::class, 'job_post_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('branch');
    }
}
