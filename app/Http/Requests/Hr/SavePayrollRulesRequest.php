<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;
use App\Services\Hr\PayrollRules;
use Illuminate\Validation\Rule;

class SavePayrollRulesRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'hr-settings.edit';
    }

    public function rules(): array
    {
        $company = $this->input('scope') === 'company';
        $rules = [
            'scope' => ['required', 'in:company,department,employee'],
            'scope_id' => [$company ? 'nullable' : 'required', 'integer', ...($company ? [] : [Rule::exists($this->input('scope') === 'employee' ? 'employees' : 'departments', 'id')])],
            'leave_year_start_month' => [$company ? 'required' : 'nullable', 'integer', 'between:1,12'],
            'rules' => ['required', 'array:'.implode(',', array_keys(PayrollRules::RULES))],
        ];
        foreach (PayrollRules::RULES as $key => [, , $spec]) {
            // Below the company level an empty rule means "as above".
            $need = $company && $spec !== 'shift' ? 'required' : 'nullable';
            $rules["rules.{$key}"] = match (true) {
                $spec === 'shift' => [$need, 'integer', 'exists:shifts,id'],
                $spec === 'days' => [$need, 'array'],
                is_string(array_key_first($spec)) => [$need, Rule::in(array_keys($spec))],
                default => [$need, ...$spec],
            };
        }
        $rules['rules.weekly_off.*'] = ['in:none,0,1,2,3,4,5,6', 'distinct'];

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $rules = (array) $this->input('rules');
        $days = array_values(array_filter((array) ($rules['weekly_off'] ?? []), fn ($d) => $d !== '' && $d !== null));
        $rules['weekly_off'] = $days === [] ? null : (in_array('none', $days, true) ? ['none'] : $days);
        $this->merge(['rules' => $rules]);
    }

    public function attributes(): array
    {
        return collect(PayrollRules::RULES)->mapWithKeys(fn ($r, $k) => ["rules.{$k}" => strtolower($r[0])])->all();
    }
}
