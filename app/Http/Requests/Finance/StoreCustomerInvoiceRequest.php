<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;
use Illuminate\Validation\Rule;

class StoreCustomerInvoiceRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'customer-invoices.create';
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('currency_code') === app(AccountingSettings::class)->baseCurrency()) {
            $this->merge(['exchange_rate' => '1']);
        }
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', Rule::exists('customers', 'id')->withoutTrashed()],
            'bank_id' => ['nullable', 'exists:banks,id'],
            'currency_code' => ['required', Rule::exists('currencies', 'currency_code')->where('status', true)],
            'exchange_rate' => self::rate(true),
            'is_opening' => ['nullable', 'boolean'],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:invoice_date'],
            'tax_amount' => self::money(false, '0'),
            'discount_amount' => self::money(false, '0'),
            'remarks' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.is_fixed_charge' => ['nullable', 'boolean'],
            'items.*.supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->withoutTrashed()],
            'items.*.inspection_type_id' => ['nullable', 'exists:inspection_types,id'],
            'items.*.po_invoice_no' => ['nullable', 'string', 'max:255'],
            'items.*.item_date' => ['nullable', 'date'],
            'items.*.amount' => self::money(true, '0'),
        ];
    }

    public function messages(): array
    {
        return ['exchange_rate.required' => 'Enter the exchange rate to PKR.'];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $subtotal = Money::sum(array_column($this->input('items'), 'amount'));
            $discount = Money::of($this->input('discount_amount') ?: '0');
            if (Money::cmp($discount, $subtotal) > 0) {
                $validator->errors()->add('discount_amount', 'The discount is more than the invoice.');
            } elseif (! Money::isPositive(Money::sub(Money::add($subtotal, $this->input('tax_amount') ?: '0'), $discount))) {
                $validator->errors()->add('items', 'The invoice total must be more than zero.');
            }
        }];
    }
}
