<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;
use App\Models\LedgerAccount;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;

class StoreCreditNoteRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'credit-notes.create';
    }

    public function rules(): array
    {
        return [
            'credit_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(AccountingSettings::class)->today(), 'after_or_equal:'.$this->route('customerInvoice')->documentDate()],
            'amount' => self::money(),
            'tax_amount' => self::money(false, '0'),
            'ledger_account_id' => ['required', 'integer'],
            'reason' => self::reason(),
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $invoice = $this->route('customerInvoice');
            if (! LedgerAccount::query()->manual()->whereKey($this->input('ledger_account_id'))->exists()) {
                $validator->errors()->add('ledger_account_id', 'Choose an income or expense account that can be used.');
            }
            if (! $invoice->isPosted()) {
                $validator->errors()->add('amount', 'Only an issued invoice can be credited.');
            } elseif (Money::cmp($this->input('amount'), $invoice->amount_due) > 0) {
                $validator->errors()->add('amount', "Only {$invoice->currency} ".Money::format($invoice->amount_due).' is owed on this invoice. To credit what was already paid, reverse the receipt first.');
            }
            if (Money::cmp($this->input('tax_amount') ?: '0', Money::min($this->input('amount'), $left = $invoice->creditableTax())) > 0) {
                $validator->errors()->add('tax_amount', "The tax part can't be more than the credit, or more than the {$invoice->currency_code} ".Money::format($left).' of tax not credited yet.');
            }
        }];
    }
}
