<?php

namespace App\Http\Requests\Payroll;

use App\Http\Requests\PermissionRequest;
use App\Services\Accounting\AccountingSettings;
use Illuminate\Validation\Rule;

class StorePayrollPaymentRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'payroll.pay';
    }

    public function rules(): array
    {
        $account = Rule::exists('accounts', 'id')->where('status', true)->where('currency', app(AccountingSettings::class)->baseCurrency());

        return [
            'account_id' => ['required', 'integer', $account],
            'pay_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(AccountingSettings::class)->today()],
            'amounts' => ['required', 'array', 'max:1000'],
            'amounts.*' => self::money(false, '0'),
            'cheque_no' => ['nullable', 'string', 'max:100'],
            'cheque_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function attributes(): array
    {
        return ['amounts.*' => 'amount'];
    }
}
