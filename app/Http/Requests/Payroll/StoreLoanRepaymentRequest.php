<?php

namespace App\Http\Requests\Payroll;

use App\Http\Requests\PermissionRequest;
use App\Services\Accounting\AccountingSettings;
use Illuminate\Validation\Rule;

class StoreLoanRepaymentRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'employee-loans.create';
    }

    public function rules(): array
    {
        $account = Rule::exists('accounts', 'id')->where('status', true)->where('currency', app(AccountingSettings::class)->baseCurrency());

        $writeOff = $this->input('kind') === 'write_off';

        return [
            'kind' => ['required', 'in:repayment,write_off'],
            'repay_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(AccountingSettings::class)->today()],
            'amount' => self::money(),
            'account_id' => $writeOff ? ['nullable'] : ['required', 'integer', $account],
            'reason' => $writeOff ? self::reason() : ['nullable', 'string', 'max:500'],
            'cheque_no' => ['nullable', 'string', 'max:100'],
        ];
    }
}
