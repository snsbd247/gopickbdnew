<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** চাকরির বিজ্ঞপ্তি (মডিউল recruitment) */
class JobPost extends Model
{
    public const STATES = ['draft' => ['Draft', 'gray'], 'open' => ['Open', 'green'], 'closed' => ['Closed', 'amber']];

    protected $fillable = ['slug', 'title', 'department_id', 'designation_id', 'employment_type', 'place', 'salary', 'vacancies', 'description', 'closes_on', 'status', 'created_by'];

    protected $casts = ['closes_on' => 'date', 'vacancies' => 'integer'];

    protected $attributes = ['status' => 'draft', 'employment_type' => 'full_time', 'vacancies' => 1];

    protected static function booted(): void
    {
        // আবেদন একটা একটা করে মোছা হয়, যাতে CV-র ফাইলও যায়
        static::deleting(fn (JobPost $p) => $p->applicants()->get()->each->delete());
    }

    public function applicants(): HasMany
    {
        return $this->hasMany(JobApplicant::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function scopeTaking(Builder $q): Builder
    {
        return $q->where('status', 'open')->where(fn ($w) => $w->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()));
    }

    /** @return array{0:string, 1:string} */
    public function state(): array
    {
        return $this->status === 'open' && $this->closes_on?->lt(today()) ? ['Time over', 'amber'] : self::STATES[$this->status];
    }

    public function url(): string
    {
        return url('/jobs/'.$this->slug);
    }
}
