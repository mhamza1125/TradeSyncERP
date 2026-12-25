<?php

namespace App\Http\Requests\Payroll;

use App\Http\Requests\PermissionRequest;
use Illuminate\Validation\Rule;

class AddPayrollEmployeesRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'payroll.edit';
    }

    public function rules(): array
    {
        return [
            'employee_ids' => ['required', 'array', 'max:1000'],
            'employee_ids.*' => ['integer', 'distinct', Rule::exists('employees', 'id')->whereNull('deleted_at')],
        ];
    }
}
