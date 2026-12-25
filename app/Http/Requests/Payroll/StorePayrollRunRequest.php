<?php

namespace App\Http\Requests\Payroll;

use App\Http\Requests\PermissionRequest;
use App\Services\Accounting\AccountingSettings;
use Illuminate\Validation\Rule;

class StorePayrollRunRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'payroll.create';
    }

    public function rules(): array
    {
        $today = app(AccountingSettings::class)->today();

        return [
            'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.substr($today, 0, 7)],
            // The day the salaries are booked: in the month or later, never in the future.
            'run_date' => ['required', 'date_format:Y-m-d', "before_or_equal:{$today}", 'after_or_equal:'.(preg_match('/^\d{4}-\d{2}$/', (string) $this->input('month')) ? $this->input('month').'-01' : '1900-01-01')],
            'employee_ids' => ['required', 'array', 'max:1000'],
            'employee_ids.*' => ['integer', 'distinct', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return ['employee_ids.required' => 'Choose at least one employee.'];
    }
}
