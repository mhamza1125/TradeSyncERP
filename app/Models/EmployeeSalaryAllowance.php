<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An allowance in an employee's salary: a fixed amount, or a percentage of the basic salary. */
class EmployeeSalaryAllowance extends Model
{
    protected $fillable = ['employee_salary_id', 'allowance_type_id', 'kind', 'value'];

    protected $casts = ['value' => 'decimal:2'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(AllowanceType::class, 'allowance_type_id');
    }
}
