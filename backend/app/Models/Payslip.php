<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends Model
{
    use \App\Models\Concerns\ScopedByEmployee;
    public $timestamps = false;

    protected $fillable = [
        'payroll_run_id', 'employee_id', 'basic', 'allowances', 'working_days', 'present_days', 'paid_leave_days', 'absent_days',
        'overtime_hours', 'overtime_amount', 'bonus', 'bonus_note', 'commission', 'commission_note', 'absence_deduction', 'late_count', 'late_deduction', 'advance_deduction', 'other_deduction', 'gross', 'net', 'note',
        'paid_amount', 'paid_at',
    ];

    protected $casts = [
        'basic' => 'decimal:2', 'allowances' => 'decimal:2', 'present_days' => 'decimal:1', 'paid_leave_days' => 'decimal:1', 'absent_days' => 'decimal:1',
        'overtime_hours' => 'decimal:2', 'overtime_amount' => 'decimal:2', 'bonus' => 'decimal:2', 'commission' => 'decimal:2', 'late_deduction' => 'decimal:2', 'late_count' => 'integer', 'absence_deduction' => 'decimal:2',
        'advance_deduction' => 'decimal:2', 'other_deduction' => 'decimal:2', 'gross' => 'decimal:2', 'net' => 'decimal:2',
        'paid_amount' => 'decimal:2', 'paid_at' => 'datetime',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SalaryPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    /** মোট কাটা: অনুপস্থিতি + লেট + অগ্রিম + অন্য */
    public function deductions(): float
    {
        return round((float) $this->absence_deduction + (float) $this->late_deduction + (float) $this->advance_deduction + (float) $this->other_deduction, 2);
    }

    /** বাকি বেতন (v1.43.0) */
    public function due(): float
    {
        return round(max(0, (float) $this->net - (float) $this->paid_amount), 2);
    }

    /** paid / partly / due / draft */
    public function payState(): string
    {
        if (($this->run?->status ?? 'draft') === 'draft') {
            return 'draft';
        }
        if ($this->due() <= 0) {
            return 'paid';
        }

        return (float) $this->paid_amount > 0 ? 'partly' : 'due';
    }

    public const PAY_STATES = ['draft' => ['Draft', 'gray'], 'due' => ['Due', 'amber'], 'partly' => ['Partly paid', 'blue'], 'paid' => ['Paid', 'green']];
}
