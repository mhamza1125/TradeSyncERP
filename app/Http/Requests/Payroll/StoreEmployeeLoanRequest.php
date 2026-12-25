<?php

namespace App\Http\Requests\Payroll;

use App\Http\Requests\PermissionRequest;
use App\Services\Accounting\AccountingSettings;
use Illuminate\Validation\Rule;

class StoreEmployeeLoanRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'employee-loans.create';
    }

    public function rules(): array
    {
        $account = Rule::exists('accounts', 'id')->where('status', true)->where('currency', app(AccountingSettings::class)->baseCurrency());

        return [
            'kind' => ['required', 'in:loan,advance'],
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'loan_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(AccountingSettings::class)->today()],
            'amount' => self::money(),
            'installment' => self::money(),
            'first_month' => ['required', 'date_format:Y-m', 'after_or_equal:'.substr((string) $this->input('loan_date'), 0, 7)],
            'is_opening' => ['nullable', 'boolean'],
            'account_id' => $this->boolean('is_opening') ? ['nullable'] : ['required', 'integer', $account],
            'reason' => ['nullable', 'string', 'max:500'],
            'cheque_no' => ['nullable', 'string', 'max:100'],
            'cheque_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isEmpty() && (float) $this->input('amount') / (float) $this->input('installment') > 120) {
                $validator->errors()->add('installment', 'This would take more than 120 months. Enter a larger instalment.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['installment' => 'monthly instalment', 'first_month' => 'first month', 'loan_date' => 'date'];
    }
}
