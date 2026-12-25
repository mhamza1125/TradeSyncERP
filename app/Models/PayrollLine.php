<?php

namespace App\Models;

use App\Services\Accounting\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One employee in a payroll run. */
class PayrollLine extends Model
{
    protected $fillable = [
        'payroll_run_id', 'employee_id', 'active_key', 'department_id', 'department', 'designation', 'monthly_basic', 'month_days', 'employed_days',
        'daily_rate', 'hourly_rate', 'attendance', 'present_days', 'absent_days', 'paid_leave_days', 'unpaid_leave_days', 'late_minutes', 'late_count',
        'overtime_minutes', 'earnings', 'deductions', 'net', 'carried_forward', 'fingerprint',
    ];

    protected $casts = [
        'monthly_basic' => 'decimal:2', 'daily_rate' => 'decimal:4', 'hourly_rate' => 'decimal:4', 'present_days' => 'decimal:1', 'absent_days' => 'decimal:1',
        'paid_leave_days' => 'decimal:1', 'unpaid_leave_days' => 'decimal:1', 'earnings' => 'decimal:2', 'deductions' => 'decimal:2', 'net' => 'decimal:2', 'carried_forward' => 'decimal:2',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function components(): HasMany
    {
        return $this->hasMany(PayrollComponent::class)->orderBy('sort');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PayrollPaymentLine::class);
    }

    /** Total of the given kinds of components (load them first). */
    public function total(string ...$kinds): string
    {
        return Money::sum($this->components->whereIn('kind', $kinds)->pluck('amount')->all());
    }
}
