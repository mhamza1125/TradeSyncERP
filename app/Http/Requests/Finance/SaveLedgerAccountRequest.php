<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;
use App\Models\LedgerAccount;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\Money;
use Illuminate\Validation\Rule;

class SaveLedgerAccountRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return $this->route('ledgerAccount') ? 'ledger-accounts.edit' : 'ledger-accounts.create';
    }

    public function rules(): array
    {
        $account = $this->route('ledgerAccount');

        return [
            'parent_id' => [$account && ! $account->parent_id ? 'nullable' : 'required', 'integer',
                Rule::exists('ledger_accounts', 'id')->where('is_group', true)],
            'code' => [$account ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z-]+$/', Rule::unique('ledger_accounts', 'code')->ignore($account)],
            'name' => ['required', 'string', 'max:255'],
            'is_group' => ['boolean'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            /** @var ?LedgerAccount $account */
            $account = $this->route('ledgerAccount');
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $parent = LedgerAccount::query()->find($this->integer('parent_id'));
            for ($p = $parent; $p && ! $account?->cashBankAccount; $p = $p->parent) {
                if (in_array($p->system_key, ['cash_group', 'bank_group'], true)) {
                    // Without a cash or bank account behind it, it would have no cash book and could go negative.
                    $validator->errors()->add('parent_id', 'Add cash and bank accounts under Accounting → Cash & Bank Accounts. They appear here by themselves.');
                    break;
                }
            }
            if (! $account) {
                return;
            }
            $settings = app(AccountingSettings::class);
            if ($parent && $parent->type !== $account->type) {
                $validator->errors()->add('parent_id', "Choose a group of the same type ({$account->type}).");
            }
            for ($p = $parent; $p; $p = $p->parent) {
                if ($p->id === $account->id) {
                    $validator->errors()->add('parent_id', 'An account can\'t be placed under itself.');
                    break;
                }
            }
            if ($this->boolean('is_group') !== $account->is_group && ($account->isUsed() || $account->children()->exists() || $account->system_key || $settings->uses($account) || $account->cashBankAccount)) {
                $validator->errors()->add('is_group', 'This account is in use, so it can\'t change between group and account.');
            }
            if ($account->is_active && ! $this->boolean('is_active')) {
                if ($settings->uses($account)) {
                    $validator->errors()->add('is_active', 'The system posts to this account. Choose another account under Accounting settings first.');
                } elseif ($account->cashBankAccount) {
                    $validator->errors()->add('is_active', 'Deactivate the cash or bank account under Cash and bank accounts instead.');
                } elseif ($account->children()->where('is_active', true)->exists()) {
                    $validator->errors()->add('is_active', 'Deactivate the accounts under this group first.');
                } elseif (! in_array($account->type, LedgerAccount::PROFIT_TYPES, true) && ! Money::isZero(app(BalanceService::class)->balance($account))) {
                    $validator->errors()->add('is_active', 'This account still has a balance. Clear it before deactivating.');
                }
            }
        }];
    }
}
