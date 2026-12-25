<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Days added to (or taken from) one year's entitlement, e.g. brought forward. */
class LeaveAdjustment extends Model
{
    use LogsActivity;

    protected $fillable = ['employee_id', 'leave_type_id', 'year_start', 'days', 'reason', 'created_by'];

    protected $casts = ['year_start' => 'date', 'days' => 'decimal:1'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
