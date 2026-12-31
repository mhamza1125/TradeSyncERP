<?php

namespace App\Http\Requests\Masters;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('employees.create');
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('attendance_code')) {
            $this->merge(['attendance_code' => ltrim(trim((string) $this->input('attendance_code')), '0')]); // machines pad with zeros
        }
    }

    public function rules(): array
    {
        return [
            'employee_name' => ['required', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'designation_id' => ['nullable', 'integer', 'exists:designations,id'],
            'employee_type' => ['nullable', 'in:CONTRACTUAL,PERMANENT'],
            'phone' => ['required', 'string', 'max:50'],
            'nic' => ['nullable', 'string', 'max:50'],
            'dob' => ['nullable', 'date'],
            'gender' => ['nullable', 'in:Male,Female,Other'],
            'marital_status' => ['nullable', 'in:Single,Married,Divorced,Widowed'],
            'emergency_contact' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'joining_date' => ['nullable', 'date_format:Y-m-d'],
            'leaving_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:joining_date'],
            'attendance_code' => ['nullable', 'string', 'max:30', Rule::unique('employees', 'attendance_code')->ignore($this->route('employee'))],
            'status' => ['boolean'],
            'remarks' => ['nullable', 'string'],
        ];
    }
}
