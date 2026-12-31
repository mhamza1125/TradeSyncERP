<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;
use App\Models\Account;
use App\Models\LedgerAccount;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\JournalDraft;
use App\Services\Accounting\Money;
use App\Support\PartyOptions;
use Illuminate\Validation\Rule;

class SaveVoucherRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return $this->route('voucher') ? 'vouchers.edit' : 'vouchers.create';
    }

    protected function prepareForValidation(): void
    {
        $type = $this->route('voucher')?->type ?? (string) $this->input('type');
        if ($type === 'EXPENSE') { // the "Record expense" shortcut: the account decides between cash and bank
            $account = Account::query()->find($this->integer('account_id'));
            $type = $account ? Voucher::typeFor($account, payment: true) : 'CPV';
        }
        $lines = [];
        foreach ((array) $this->input('lines', []) as $line) {
            $line = is_array($line) ? $line : [];
            $filled = array_filter([$line['ledger_account_id'] ?? null, $line['amount'] ?? null, $line['debit'] ?? null, $line['credit'] ?? null], fn ($v) => $v !== null && $v !== '' && (string) $v !== '0');
            if ($filled) {
                [$partyType, $partyId] = PartyOptions::split($line['party'] ?? null);
                $lines[] = ['party_type' => $partyType, 'party_id' => $partyId] + $line;
            }
        }
        $this->merge(['type' => $type, 'lines' => $type === 'JV' ? $this->withOtherSide($lines) : $lines]);
    }

    /** One line and an opposite account are enough for a journal voucher: the other side is added here. */
    private function withOtherSide(array $lines): array
    {
        $account = $this->input('balance_account_id');
        $amounts = array_merge(array_column($lines, 'debit'), array_column($lines, 'credit'));
        if (! $account || array_filter($amounts, fn ($a) => $a !== null && ! preg_match('/^\d{0,13}(\.\d{0,2})?$/', (string) $a))) {
            return $lines;
        }
        $gap = Money::sub(Money::sum(array_column($lines, 'debit')), Money::sum(array_column($lines, 'credit')));
        if (! Money::isZero($gap)) {
            $lines[] = ['party_type' => null, 'party_id' => null, 'ledger_account_id' => $account, 'debit' => Money::isNegative($gap) ? ltrim($gap, '-') : null,
                'credit' => Money::isPositive($gap) ? $gap : null, 'description' => count($lines) === 1 ? ($lines[0]['description'] ?? null) : null];
        }

        return $lines;
    }

    public function rules(): array
    {
        $type = $this->input('type');
        $journal = in_array($type, ['JV', 'OB'], true);
        $contra = $type === 'CONTRA';
        $active = fn () => Rule::exists('accounts', 'id')->where('status', true);

        return [
            'type' => ['required', Rule::in(array_keys(Voucher::TYPES))],
            'voucher_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(AccountingSettings::class)->today()],
            'account_id' => $journal ? ['prohibited'] : ['required', 'integer', $active()],
            'to_account_id' => $contra ? ['required', 'integer', 'different:account_id', $active()] : ['prohibited'],
            'exchange_rate' => self::rate(),
            'amount' => $contra ? self::money() : ['prohibited'],
            'to_amount' => $contra ? self::money(false) : ['prohibited'],
            'paid_to' => ['nullable', 'string', 'max:255'],
            // A bank payment is matched to the bank statement by its cheque or transfer reference.
            'cheque_no' => [$type === 'BPV' ? 'required' : 'nullable', 'string', 'max:100'],
            'cheque_date' => ['nullable', 'date_format:Y-m-d'],
            'narration' => ['nullable', 'string', 'max:1000'], // left empty, the ledger names the accounts and the payee (Voucher::describe)
            'balance_account_id' => [$type === 'JV' ? 'nullable' : 'prohibited', 'integer'],
            'lines' => $contra ? ['array', 'max:0'] : ['required', 'array', 'min:1', 'max:200'],
            'lines.*.ledger_account_id' => ['required', 'integer', 'exists:ledger_accounts,id'],
            'lines.*.amount' => $journal || $contra ? ['prohibited'] : self::money(),
            'lines.*.debit' => $journal ? self::money(false, '0') : ['prohibited'],
            'lines.*.credit' => $journal ? self::money(false, '0') : ['prohibited'],
            'lines.*.exchange_rate' => self::rate(),
            'lines.*.party_type' => ['nullable', 'string'],
            'lines.*.party_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['lines.*.ledger_account_id' => 'account', 'lines.*.amount' => 'amount', 'lines.*.debit' => 'debit', 'lines.*.credit' => 'credit',
            'account_id' => 'cash or bank account', 'to_account_id' => 'receiving account', 'to_amount' => 'amount received'];
    }

    public function messages(): array
    {
        return ['voucher_date.before_or_equal' => 'The date can\'t be in the future.', 'lines.required' => 'Enter at least one line.', 'cheque_no.required' => 'Enter the cheque or transfer reference: a bank payment is matched to the bank statement by it.'];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $type = $this->input('type');
            $base = app(AccountingSettings::class)->baseCurrency();
            $account = Account::query()->find($this->input('account_id'));

            $needed = match ($type) {
                'CPV', 'CRV' => 'Cash', 'BPV', 'BRV' => 'Bank', default => null
            };
            if ($needed && $account->account_type !== $needed) {
                $validator->errors()->add('account_id', "A {$type} needs a ".strtolower($needed).' account.');
            }
            if ($type === 'BPV' && $account && ($used = Voucher::chequeUsedOn($account->id, (string) $this->input('cheque_no'), $this->route('voucher')?->id))) {
                $validator->errors()->add('cheque_no', "Cheque or reference {$this->input('cheque_no')} is already used on {$used->number} from {$account->account_name}.");
            }
            if ($account && $type !== 'CONTRA' && $account->currency !== $base && ! $this->filled('exchange_rate')) {
                $validator->errors()->add('exchange_rate', "Enter the exchange rate: {$account->account_name} is in {$account->currency}.");
            }
            if ($type === 'CONTRA') {
                $to = Account::query()->find($this->input('to_account_id'));
                $same = $to->currency === $account->currency;
                if ($account->currency !== $base && $to->currency !== $base && ! $this->filled('exchange_rate')) {
                    $validator->errors()->add('exchange_rate', "Enter the {$account->currency} rate to {$base}: neither account is in {$base}.");
                }
                if (! $same && ! $this->filled('to_amount')) {
                    $validator->errors()->add('to_amount', "Enter the {$to->currency} amount received: the accounts have different currencies.");
                } elseif ($same && $this->filled('to_amount') && Money::cmp($this->input('to_amount'), $this->input('amount')) !== 0) {
                    $validator->errors()->add('to_amount', 'Both accounts use the same currency, so the amounts must be equal. Enter bank charges as a separate voucher.');
                }

                return;
            }

            $accounts = LedgerAccount::query()->with('cashBankAccount')->findMany(array_column($this->input('lines'), 'ledger_account_id'))->keyBy('id');
            [$debits, $credits] = ['0.00', '0.00'];
            foreach ($this->input('lines') as $i => $line) {
                $ledger = $accounts[$line['ledger_account_id']];
                $problem = match (true) {
                    $ledger->is_group => "{$ledger->label} is a group. Choose an account under it.",
                    ! $ledger->is_active => "{$ledger->label} is inactive.",
                    $ledger->party_type !== null => "{$ledger->label} is kept by its own documents (invoices, receipts, bills, loans, payroll), so it can't be used here.",
                    $ledger->cashBankAccount !== null && $type !== 'OB' => $type === 'JV' ? 'A journal voucher can\'t touch cash or bank. Use a payment, receipt or contra voucher.' : 'Use a contra voucher to move money between cash and bank accounts.',
                    default => null,
                };
                if ($problem) {
                    $validator->errors()->add("lines.{$i}.ledger_account_id", $problem);
                }
                if (! empty($line['party_type']) && ! JournalDraft::PARTIES[$line['party_type']]::query()->whereKey($line['party_id'])->exists()) {
                    $validator->errors()->add("lines.{$i}.party", 'This person or company no longer exists.');
                }
                if (in_array($type, ['JV', 'OB'], true)) {
                    [$d, $c] = [Money::of($line['debit'] ?? '0'), Money::of($line['credit'] ?? '0')];
                    if (Money::isZero($d) === Money::isZero($c)) {
                        $validator->errors()->add("lines.{$i}.debit", 'Enter either a debit or a credit.');
                    }
                    $currency = $ledger->cashBankAccount->currency ?? $base;
                    if ($currency !== $base && empty($line['exchange_rate'])) {
                        $validator->errors()->add("lines.{$i}.exchange_rate", "Enter the rate: this account is in {$currency}.");
                    }
                    [$debits, $credits] = [Money::add($debits, $d), Money::add($credits, $c)];
                }
            }
            if ($type === 'JV' && Money::cmp($debits, $credits) !== 0) {
                $validator->errors()->add('lines', 'Debits ('.Money::format($debits).') and credits ('.Money::format($credits).') must be equal. Choose an opposite account to add the other side automatically.');
            }
        }];
    }
}
