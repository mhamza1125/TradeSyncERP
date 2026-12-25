<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** One rule set for the company, a department or an employee. Read through App\Services\Hr\PayrollRules. */
class PayrollRule extends Model
{
    use LogsActivity;

    protected $fillable = ['scope', 'scope_id', 'rule', 'value'];

    protected $casts = [];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
