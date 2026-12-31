<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\Money;

class UpdateAccountingSettingsRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'accounting-settings.edit';
    }

    public function rules(): array
    {
        return [
            'require_second_approver' => ['sometimes', 'boolean'],
            'approval' => ['sometimes', 'array:'.implode(',', array_keys(AccountingSettings::APPROVALS))],
            'approval.*' => ['boolean'],
            'voucher_cleanup' => ['sometimes', 'boolean'],
            'year_start_month' => ['required', 'integer', 'between:1,12'],
            'timezone' => ['required', 'timezone'],
            'map' => ['required', 'array:'.implode(',', array_keys(AccountingSettings::ACCOUNT_MAP))],
            'map.*' => ['required', 'integer', 'exists:ledger_accounts,id'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $settings = app(AccountingSettings::class);
            if ((string) $this->input('year_start_month') !== $settings->get('year_start_month') && JournalEntry::query()->exists()) {
                $validator->errors()->add('year_start_month', 'The start month can\'t change once anything is posted.');
            }
            foreach ($this->input('map') as $purpose => $id) {
                $current = $settings->account($purpose);
                if ($current->id === (int) $id) {
                    continue;
                }
                $new = LedgerAccount::query()->find($id);
                $label = AccountingSettings::ACCOUNT_MAP[$purpose];
                if ($new->is_group || ! $new->is_active || $new->cashBankAccount()->exists() || $new->type !== $current->type || $new->party_type !== $current->party_type) {
                    $validator->errors()->add("map.{$purpose}", "{$label}: choose an active {$current->type} account".($current->party_type ? " kept per {$current->party_type}." : '.'));
                } elseif ($current->party_type && ! Money::isZero(app(BalanceService::class)->balance($current))) {
                    // Open documents settle against the account they were posted to.
                    $validator->errors()->add("map.{$purpose}", "{$label}: {$current->label} still has a balance, so it can't be replaced.");
                }
            }
        }];
    }
}
