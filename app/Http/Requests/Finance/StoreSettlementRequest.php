<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;
use App\Models\Account;
use App\Models\LedgerAccount;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;
use Illuminate\Validation\Rule;

/** Customer receipts and supplier payments, use of advances, and refunds. The side (customer/supplier) comes from the route. */
class StoreSettlementRequest extends PermissionRequest
{
    public function side(): string
    {
        return $this->route()->defaults['side'];
    }

    protected function permission(): string
    {
        return $this->side() === 'customer' ? 'customer-payments.create' : 'supplier-payments.create';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'party_type' => $this->side(),
            'allocations' => array_filter((array) $this->input('allocations', []), fn ($a) => $a !== null && $a !== '' && ! (is_numeric($a) && (float) $a === 0.0)),
        ]);
    }

    public function rules(): array
    {
        $kind = $this->input('kind');
        $money = $kind === 'money';
        $cash = $kind !== 'apply_advance';
        $base = app(AccountingSettings::class)->baseCurrency();
        $party = $this->side() === 'customer' ? Rule::exists('customers', 'id')->withoutTrashed() : Rule::exists('suppliers', 'id')->where('is_vendor', true)->withoutTrashed();

        return [
            'party_type' => ['required'],
            'kind' => ['required', Rule::in(['money', 'apply_advance', 'refund'])],
            'party_id' => ['required', 'integer', $party],
            'currency' => ['required', Rule::exists('currencies', 'currency_code')],
            'settle_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(AccountingSettings::class)->today()],
            'account_id' => $cash ? ['required', 'integer', Rule::exists('accounts', 'id')->where('status', true)] : ['prohibited'],
            'exchange_rate' => self::rate($cash && $this->input('currency') !== $base),
            'amount' => $cash ? self::money() : ['prohibited'],
            'withholding_tax' => $money && $this->side() === 'customer' ? self::money(false, '0') : ['prohibited'],
            'deduction' => $money && $this->side() === 'customer' ? self::money(false, '0') : ['prohibited'],
            'deduction_account_id' => ['nullable', 'integer'],
            'bank_charges' => $cash ? self::money(false, '0') : ['prohibited'],
            'bank_amount' => $cash ? self::money(false) : ['prohibited'],
            'cheque_no' => ['nullable', 'string', 'max:100'],
            'cheque_date' => ['nullable', 'date_format:Y-m-d'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'allocations' => $kind === 'refund' ? ['array', 'max:0'] : [$kind === 'apply_advance' ? 'required' : 'nullable', 'array', 'max:300'],
            'allocations.*' => self::money(),
        ];
    }

    public function messages(): array
    {
        return ['allocations.required' => 'Choose at least one document to use the advance on.', 'exchange_rate.required' => 'Enter the exchange rate to PKR.',
            'settle_date.before_or_equal' => 'The date can\'t be in the future.'];
    }

    public function attributes(): array
    {
        return ['party_id' => $this->side(), 'settle_date' => 'date', 'account_id' => 'cash or bank account', 'allocations.*' => 'amount'];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty() || $this->input('kind') !== 'money') {
                return;
            }
            $total = Money::add($this->input('amount'), $this->input('withholding_tax') ?: '0', $this->input('deduction') ?: '0');
            $allocated = Money::sum($this->input('allocations', []));
            if (Money::cmp($allocated, $total) > 0) {
                $validator->errors()->add('allocations', 'You matched '.Money::format($allocated).', but the total to match is '.Money::format($total).'.');
            } elseif (Money::isPositive($this->input('deduction') ?: '0') && Money::cmp($allocated, $total) !== 0) {
                $validator->errors()->add('deduction', 'A deduction must belong to an invoice: match the whole amount.');
            }
            if (Money::isPositive($this->input('bank_charges') ?: '0') && Account::query()->whereKey($this->input('account_id'))->value('account_type') === 'Cash') {
                $validator->errors()->add('bank_charges', 'A cash account has no bank charges.');
            }
            if ($this->filled('deduction_account_id') && ! LedgerAccount::query()->manual()->whereKey($this->input('deduction_account_id'))->exists()) {
                $validator->errors()->add('deduction_account_id', 'This account can\'t be used.');
            }
        }];
    }
}
