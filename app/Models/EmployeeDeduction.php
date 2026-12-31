<?php

namespace App\Models;

use App\Services\Accounting\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** One broken rule of one employee. The next payroll takes it, once. */
class EmployeeDeduction extends Model
{
    use LogsActivity;

    protected $fillable = ['employee_id', 'deduction_type_id', 'incident_date', 'basis', 'value', 'note', 'status', 'cancel_reason', 'created_by', 'cancelled_by'];

    protected $casts = ['incident_date' => 'date', 'value' => 'decimal:2'];

    protected $attributes = ['status' => 'Active'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DeductionType::class, 'deduction_type_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function components(): HasMany
    {
        return $this->hasMany(PayrollComponent::class);
    }

    /** Where a payroll that still counts has taken it. */
    public function scopeTaken($query, ?int $exceptRunId = null)
    {
        return $query->whereHas('components.line.run', fn ($q) => $q->whereNotIn('doc_status', ['Cancelled', 'Reversed'])->when($exceptRunId, fn ($q) => $q->whereKeyNot($exceptRunId)));
    }

    public function amountText(): string
    {
        return $this->basis === 'days' ? (float) $this->value.' '.((float) $this->value === 1.0 ? 'day' : 'days').' of basic pay' : 'PKR '.Money::format($this->value);
    }
}
