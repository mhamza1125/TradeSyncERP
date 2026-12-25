<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A public or company holiday: nobody is expected at work. */
class Holiday extends Model
{
    use LogsActivity;

    protected $fillable = ['holiday_date', 'name'];

    protected $casts = ['holiday_date' => 'date'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
