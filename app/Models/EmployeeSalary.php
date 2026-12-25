<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A salary in force from a date. The latest one that has started applies. */
class EmployeeSalary extends Model
{
    use LogsActivity;

    protected $fillable = ['employee_id', 'effective_from', 'basic', 'note', 'created_by'];

    protected $casts = ['effective_from' => 'date', 'basic' => 'decimal:2'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function allowances(): HasMany
    {
        return $this->hasMany(EmployeeSalaryAllowance::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
