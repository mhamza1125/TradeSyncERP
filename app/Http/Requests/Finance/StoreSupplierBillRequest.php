<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;
use App\Models\LedgerAccount;
use App\Models\SupplierBill;
use App\Services\Accounting\AccountingSettings;
use Illuminate\Validation\Rule;

class StoreSupplierBillRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'supplier-bills.create';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'lines' => array_values(array_filter((array) $this->input('lines', []), fn ($l) => is_array($l) && (($l['amount'] ?? '') !== '' || ($l['ledger_account_id'] ?? '') !== ''))),
        ] + ($this->input('currency_code') === app(AccountingSettings::class)->baseCurrency() ? ['exchange_rate' => '1'] : []));
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('is_vendor', true)->withoutTrashed()],
            'purchase_order_id' => ['nullable', 'exists:purchase_orders,id'],
            'supplier_reference' => ['nullable', 'string', 'max:100'],
            'bill_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(AccountingSettings::class)->today()],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:bill_date'],
            'currency_code' => ['required', Rule::exists('currencies', 'currency_code')->where('status', true)],
            'exchange_rate' => self::rate(true),
            'is_opening' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.ledger_account_id' => ['required', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.amount' => self::money(),
        ];
    }

    public function attributes(): array
    {
        return ['lines.*.ledger_account_id' => 'account', 'lines.*.amount' => 'amount'];
    }

    public function messages(): array
    {
        return ['exchange_rate.required' => 'Enter the exchange rate to PKR.', 'supplier_id.exists' => 'Choose a supplier marked as "we buy from them".'];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $usable = LedgerAccount::query()->manual()->whereIn('id', array_column($this->input('lines'), 'ledger_account_id'))->pluck('id')->all();
            foreach ($this->input('lines') as $i => $line) {
                if (! in_array((int) $line['ledger_account_id'], $usable, true)) {
                    $validator->errors()->add("lines.{$i}.ledger_account_id", 'This account can\'t be used on a bill.');
                }
            }
            // The same supplier bill entered twice is the most common payables mistake.
            if ($this->filled('supplier_reference') && $duplicate = SupplierBill::query()->where('supplier_id', $this->input('supplier_id'))
                ->where('supplier_reference', $this->input('supplier_reference'))->whereNotIn('doc_status', ['Cancelled', 'Reversed'])
                ->when($this->route('supplierBill'), fn ($q, $b) => $q->whereKeyNot($b->id))->value('number')) {
                $validator->errors()->add('supplier_reference', "This supplier bill is already entered as {$duplicate}.");
            }
        }];
    }
}
