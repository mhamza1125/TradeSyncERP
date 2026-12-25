<?php

namespace App\Services\Conversion;

use App\Models\Account;
use App\Models\Transaction;
use App\Services\Accounting\Money;

/**
 * Balances as the old cash book had them, for the before-and-after comparison only.
 * An old transaction names one account twice and its type gives the direction; a transfer goes from credit to debit.
 * Voided transactions never counted.
 */
class OldCashBook
{
    /** Signed effect of one transaction on an account. */
    public static function effect(Transaction $txn, int $accountId): string
    {
        $in = $txn->transaction_type === 'CustomerReceipt'
            || ($txn->transaction_type === 'JournalEntry' && (int) $txn->debit_account_id === $accountId);

        return $in ? Money::of($txn->amount) : Money::neg($txn->amount);
    }

    public function balanceAt(Account $account, string $date): string
    {
        $effect = Transaction::query()->notVoided()
            ->where(fn ($q) => $q->where('debit_account_id', $account->id)->orWhere('credit_account_id', $account->id))
            ->where('transaction_date', '<=', $date)->toBase()
            ->selectRaw("COALESCE(SUM(CASE WHEN transaction_type = 'CustomerReceipt' THEN amount
                WHEN transaction_type = 'JournalEntry' AND debit_account_id = ? THEN amount ELSE -amount END), 0) AS s", [$account->id])->value('s');

        return Money::add($account->opening_balance, $effect);
    }
}
