<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One earning or deduction on a payroll line: the calculated value, the value entered instead of it, and what was finally paid or taken. */
class PayrollComponent extends Model
{
    public $timestamps = false;

    protected $fillable = ['payroll_line_id', 'sort', 'kind', 'label', 'allowance_type_id', 'employee_loan_id', 'employee_deduction_id', 'calculated', 'entered', 'reason', 'amount'];

    protected $casts = ['calculated' => 'decimal:2', 'entered' => 'decimal:2', 'amount' => 'decimal:2'];

    public const EARNINGS = ['basic', 'allowance', 'overtime'];

    /** In the order they are taken when the pay doesn't cover everything. */
    public const DEDUCTIONS = ['absence', 'late', 'brought_forward', 'penalty', 'other', 'advance', 'loan'];

    public function line(): BelongsTo
    {
        return $this->belongsTo(PayrollLine::class, 'payroll_line_id');
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(EmployeeLoan::class, 'employee_loan_id');
    }

    public function isEarning(): bool
    {
        return in_array($this->kind, self::EARNINGS, true);
    }
}
