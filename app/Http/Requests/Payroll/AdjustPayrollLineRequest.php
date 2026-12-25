<?php

namespace App\Http\Requests\Payroll;

use App\Http\Requests\PermissionRequest;

class AdjustPayrollLineRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'payroll.edit';
    }

    public function rules(): array
    {
        return [
            'values' => ['nullable', 'array', 'max:100'],
            'values.*.entered' => self::money(false, '0'),
            'values.*.reason' => ['nullable', 'required_with:values.*.entered', 'string', 'min:3', 'max:500'],
            'others' => ['nullable', 'array', 'max:20'],
            'others.*.label' => ['nullable', 'required_with:others.*.amount', 'string', 'max:150'],
            'others.*.amount' => ['required_with:others.*.label', ...self::money(false)],
            'others.*.reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Rows left empty are ignored.
        $this->merge(['others' => array_values(array_filter((array) $this->input('others'), fn ($r) => is_array($r) && (filled($r['label'] ?? null) || filled($r['amount'] ?? null))))]);
    }

    public function attributes(): array
    {
        return ['values.*.entered' => 'value', 'values.*.reason' => 'reason', 'others.*.label' => 'description', 'others.*.amount' => 'amount'];
    }

    public function messages(): array
    {
        return ['values.*.reason.required_with' => 'Give a reason for the value you typed.'];
    }
}
