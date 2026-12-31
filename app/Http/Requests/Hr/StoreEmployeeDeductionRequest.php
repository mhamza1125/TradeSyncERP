<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;
use App\Models\DeductionType;
use App\Services\Accounting\AccountingSettings;
use Illuminate\Validation\Rule;

class StoreEmployeeDeductionRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'employee-deductions.edit';
    }

    public function rules(): array
    {
        $days = DeductionType::query()->whereKey($this->integer('deduction_type_id'))->value('basis') === 'days';

        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->withoutTrashed()],
            'deduction_type_id' => ['required', 'integer', Rule::exists('deduction_types', 'id')->where('is_active', true)],
            'incident_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(AccountingSettings::class)->today()],
            'value' => $days ? ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:31'] : self::money(false),
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['deduction_type_id' => 'rule', 'incident_date' => 'date', 'value' => 'amount or days', 'employee_id' => 'employee'];
    }
}
