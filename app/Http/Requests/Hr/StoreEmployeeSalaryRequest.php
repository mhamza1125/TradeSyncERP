<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeSalaryRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'salary-figures.edit';
    }

    public function rules(): array
    {
        return [
            'effective_from' => ['required', 'date_format:Y-m-d', Rule::unique('employee_salaries')->where('employee_id', $this->route('employee')->id)],
            'basic' => self::money(true, '0'),
            'note' => ['nullable', 'string', 'max:500'],
            'allowances' => ['nullable', 'array', 'max:50'],
            'allowances.*.allowance_type_id' => ['nullable', 'integer', 'distinct', Rule::exists('allowance_types', 'id')->where('is_active', true)],
            'allowances.*.kind' => ['required_with:allowances.*.allowance_type_id', 'nullable', 'in:fixed,percent'],
            'allowances.*.value' => ['required_with:allowances.*.allowance_type_id', ...self::money(false)],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $employee = $this->route('employee');
            $date = $this->input('effective_from');
            // One salary applies to a whole month, so a change starts on the 1st. Only the first salary may start on the joining date.
            if (substr($date, 8) !== '01' && $date !== $employee->joining_date?->toDateString()) {
                $validator->errors()->add('effective_from', 'A salary starts on the 1st of a month, or on the joining date.');
            }
            foreach ($this->input('allowances') ?? [] as $i => $row) {
                if (($row['kind'] ?? '') === 'percent' && (float) ($row['value'] ?? 0) > 100) {
                    $validator->errors()->add("allowances.{$i}.value", 'A percentage can\'t be more than 100.');
                }
            }
        }];
    }

    public function attributes(): array
    {
        return ['effective_from' => 'start date', 'basic' => 'basic salary', 'allowances.*.value' => 'allowance', 'allowances.*.allowance_type_id' => 'allowance type'];
    }

    public function messages(): array
    {
        return ['effective_from.unique' => 'There is already a salary from this date.'];
    }
}
