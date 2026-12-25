<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** One employee on one day. */
class AttendanceRecord extends Model
{
    use LogsActivity;

    protected $fillable = ['employee_id', 'work_date', 'status', 'time_in', 'time_out', 'late_minutes', 'overtime_minutes', 'source', 'note', 'entered_by'];

    protected $casts = ['work_date' => 'date'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
