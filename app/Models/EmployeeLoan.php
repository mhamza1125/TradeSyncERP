<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A loan or a salary advance. It counts once its voucher is posted; the balance is calculated by LoanService. */
class EmployeeLoan extends Model
{
    use LogsActivity;

    protected $fillable = [
        'number', 'kind', 'employee_id', 'loan_date', 'amount', 'installment', 'first_month', 'reason', 'is_opening', 'account_id', 'voucher_id', 'created_by',
    ];

    protected $casts = ['loan_date' => 'date', 'amount' => 'decimal:2', 'installment' => 'decimal:2', 'is_opening' => 'boolean'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('month');
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class)->orderBy('repay_date');
    }

    public function title(): string
    {
        return $this->kind === 'loan' ? 'Employee loan' : 'Salary advance';
    }

    /** The setting that names its control account. */
    public function purpose(): string
    {
        return $this->kind === 'loan' ? 'employee_loans' : 'salary_advances';
    }
}
