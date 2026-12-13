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
        'overtime_hours', 'overtime_amount', 'bonus', 'absence_deduction', 'advance_deduction', 'other_deduction', 'gross', 'net', 'note',
    ];

    protected $casts = [
        'basic' => 'decimal:2', 'allowances' => 'decimal:2', 'present_days' => 'decimal:1', 'paid_leave_days' => 'decimal:1', 'absent_days' => 'decimal:1',
        'overtime_hours' => 'decimal:2', 'overtime_amount' => 'decimal:2', 'bonus' => 'decimal:2', 'absence_deduction' => 'decimal:2',
        'advance_deduction' => 'decimal:2', 'other_deduction' => 'decimal:2', 'gross' => 'decimal:2', 'net' => 'decimal:2',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
