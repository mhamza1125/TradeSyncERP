<?php

namespace App\Models;

use App\Models\Concerns\HasWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Salaries of one month. A month may have several runs, but an employee is in only one of them (payroll_lines.active_key). */
class PayrollRun extends Model
{
    use HasWorkflow, LogsActivity;

    protected $fillable = ['number', 'month', 'run_date', 'note', 'earnings', 'deductions', 'net'];

    protected $casts = ['run_date' => 'date', 'earnings' => 'decimal:2', 'deductions' => 'decimal:2', 'net' => 'decimal:2'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function documentLabel(): string
    {
        return $this->number;
    }

    public function monthName(): string
    {
        return date('F Y', strtotime("{$this->month}-01"));
    }

    public function visibleTo(User $user): bool
    {
        return $user->can('salary-figures.view');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PayrollPayment::class)->orderBy('id');
    }
}
