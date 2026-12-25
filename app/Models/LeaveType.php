<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A kind of leave with its yearly entitlement in days. */
class LeaveType extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'is_paid', 'yearly_days', 'is_active'];

    protected $casts = ['is_paid' => 'boolean', 'yearly_days' => 'decimal:1', 'is_active' => 'boolean'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }
}
