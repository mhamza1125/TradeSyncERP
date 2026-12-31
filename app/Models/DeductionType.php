<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A company rule (SOP) that costs a fixed amount or a number of days' pay when it is broken. */
class DeductionType extends Model
{
    use LogsActivity;

    public const BASES = ['fixed' => 'Fixed amount (PKR)', 'days' => 'Days of basic pay'];

    protected $fillable = ['name', 'basis', 'default_value', 'is_active'];

    protected $casts = ['default_value' => 'decimal:2', 'is_active' => 'boolean'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(EmployeeDeduction::class);
    }
}
