<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** One employee's attendance typed for a whole month, instead of day by day. */
class AttendanceSummary extends Model
{
    use LogsActivity;

    protected $fillable = ['employee_id', 'month', 'present_days', 'absent_days', 'late_minutes', 'late_count', 'overtime_minutes', 'source', 'note', 'entered_by'];

    protected $casts = ['present_days' => 'decimal:1', 'absent_days' => 'decimal:1'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
