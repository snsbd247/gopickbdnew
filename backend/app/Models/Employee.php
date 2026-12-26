<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** কর্মী (ফেজ ১৪) */
class Employee extends Model
{
    use \App\Models\Concerns\BelongsToBranch;
    public const STATUSES = ['active' => 'Active', 'resigned' => 'Resigned', 'terminated' => 'Terminated'];
    public const TYPES = ['full_time' => 'Full time', 'part_time' => 'Part time', 'contract' => 'Contract'];

    protected $fillable = [
        'branch_id', 'employee_code', 'device_user_id', 'name', 'phone', 'email', 'nid', 'address', 'photo', 'department_id', 'designation_id', 'user_id',
        'joining_date', 'employment_type', 'status', 'exit_date', 'basic_salary', 'house_rent', 'medical', 'conveyance',
        'other_allowance', 'salary_method', 'salary_account', 'emergency_contact', 'documents', 'notes',
    ];

    protected $casts = [
        'joining_date' => 'date', 'exit_date' => 'date', 'documents' => 'array',
        'nid' => 'encrypted', 'salary_account' => 'encrypted', // DB-তে encrypted (নিরাপত্তা অডিট)
        'basic_salary' => 'decimal:2', 'house_rent' => 'decimal:2', 'medical' => 'decimal:2', 'conveyance' => 'decimal:2', 'other_allowance' => 'decimal:2',
    ];

    /** বেতনের ঘরগুলো — বদলালে salary_changes-এ লেখা হয় */
    public const SALARY_FIELDS = ['basic_salary', 'house_rent', 'medical', 'conveyance', 'other_allowance'];

    /** বেতন বদলের কারণ আর তারিখ (ফর্ম থেকে; DB কলাম নয়) */
    public ?string $salaryReason = null;

    public ?string $salaryFrom = null;

    /** DB ডিফল্টের সাথে মিল — নতুন মডেলেও মান থাকে */
    protected $attributes = ['status' => 'active', 'employment_type' => 'full_time', 'salary_method' => 'cash'];

    protected static function booted(): void
    {
        // বেতন বৃদ্ধির ইতিহাস (v1.47.0): কে, কবে, আগের আর নতুন বেতন, কারণ
        static::updating(function (Employee $e) {
            $before = collect(self::SALARY_FIELDS)->mapWithKeys(fn ($f) => [$f => (float) $e->getOriginal($f)]);
            $after = collect(self::SALARY_FIELDS)->mapWithKeys(fn ($f) => [$f => (float) $e->{$f}]);
            if ($before->all() !== $after->all() && ! \App\Sync\Node::isLocal()) {
                SalaryChange::create([
                    'employee_id' => $e->id, 'changed_on' => $e->salaryFrom ?: now()->toDateString(),
                    'old_basic' => $before['basic_salary'], 'new_basic' => $after['basic_salary'], 'old_gross' => round($before->sum(), 2), 'new_gross' => round($after->sum(), 2),
                    'reason' => $e->salaryReason ?: null, 'created_by' => auth()->id(),
                ]);
            }
            $e->salaryReason = $e->salaryFrom = null;
        });
        // হাজিরা মেশিনের user ID বসানো/বদলানো হলে আগের পাঞ্চগুলো তার নামে (মডিউল biometric)
        static::saved(function (Employee $e) {
            if ($e->wasChanged('device_user_id') || ($e->wasRecentlyCreated && $e->device_user_id)) {
                app(\App\Services\Hrm\Biometric::class)->link($e);
            }
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(SalaryAdvance::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function salaryPayments(): HasMany
    {
        return $this->hasMany(SalaryPayment::class);
    }

    public function salaryChanges(): HasMany
    {
        return $this->hasMany(SalaryChange::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(StaffTask::class);
    }

    public function allowances(): float
    {
        return round((float) $this->house_rent + (float) $this->medical + (float) $this->conveyance + (float) $this->other_allowance, 2);
    }

    public function grossSalary(): float
    {
        return round((float) $this->basic_salary + $this->allowances(), 2);
    }

    public static function nextCode(): string
    {
        $last = self::withoutGlobalScope('branch')->where('employee_code', 'like', 'EMP-%')->orderByDesc('id')->value('employee_code');

        return 'EMP-'.str_pad((string) ($last ? (int) substr($last, 4) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
