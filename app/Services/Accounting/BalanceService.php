<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Balances, always calculated from the journals (sums run in MySQL DECIMAL, results are decimal strings). */
class BalanceService
{
    /** Balance (debits − credits) in PKR up to and including $date; null = everything. */
    public function balance(LedgerAccount|int $account, ?string $date = null): string
    {
        return $this->sum($this->lines($account, $date), 'jl.debit - jl.credit');
    }

    /** Balance (debits − credits) in the lines' own currency. Only meaningful for one-currency accounts or with $currency. */
    public function balanceFc(LedgerAccount|int $account, ?string $date = null, ?string $currency = null): string
    {
        return $this->sum($this->lines($account, $date)->when($currency, fn ($q) => $q->where('jl.currency', $currency)), 'jl.fc_debit - jl.fc_credit');
    }

    /** What a cash/bank account holds, in its own currency. */
    public function cash(Account $account, ?string $date = null): string
    {
        return $account->ledger_account_id ? $this->balanceFc((int) $account->ledger_account_id, $date) : '0.00';
    }

    /** Balances of many accounts in their lines' currency (for lists). @return \Illuminate\Support\Collection<int, string> by ledger account id */
    public function cashMany(iterable $accounts): Collection
    {
        return $this->lines()->whereIn('jl.ledger_account_id', collect($accounts)->pluck('ledger_account_id')->filter())
            ->groupBy('jl.ledger_account_id')->selectRaw('jl.ledger_account_id AS id, SUM(jl.fc_debit - jl.fc_credit) AS s')->pluck('s', 'id');
    }

    /**
     * The lowest end-of-day balance of a cash/bank account on $from or any later day, in its own currency.
     * Reads the latest committed rows (the caller holds the account's lock).
     *
     * @return array{0: string, 1: string} [balance, date]
     */
    public function lowestFrom(Account $account, string $from): array
    {
        return $this->lowest(fn () => $this->lines((int) $account->ledger_account_id), $from);
    }

    /** The same for an advance account kept per party: the lowest unused advance on $from or later, always given as a positive number. */
    public function lowestAdvance(LedgerAccount $account, int $partyId, string $currency, string $from): string
    {
        [$lowest] = $this->lowest(fn () => $this->lines($account)->where('jl.party_id', $partyId)->where('jl.currency', $currency), $from,
            $account->type === 'Liability' ? 'jl.fc_credit - jl.fc_debit' : 'jl.fc_debit - jl.fc_credit');

        return $lowest;
    }

    /** @return array{0: string, 1: string} [balance, date] */
    private function lowest(callable $lines, string $from, string $net = 'jl.fc_debit - jl.fc_credit'): array
    {
        $running = $this->sum($lines()->where('je.entry_date', '<', $from)->sharedLock(), $net);
        $lowest = null;
        $on = $from;
        $days = $lines()->where('je.entry_date', '>=', $from)->groupBy('je.entry_date')->orderBy('je.entry_date')->sharedLock()
            ->selectRaw("je.entry_date AS day, SUM({$net}) AS net")->get();
        foreach ($days as $day) {
            $running = Money::add($running, $day->net);
            if ($lowest === null || Money::cmp($running, $lowest) < 0) {
                [$lowest, $on] = [$running, $day->day];
            }
        }

        return [$lowest ?? $running, $on];
    }

    /**
     * PKR book value of taking $fc out of a foreign-currency cash/bank account: its average cost on that date.
     * Taking everything out takes the whole book value, so no PKR is left behind on an empty account.
     */
    public function carryingValue(Account $account, string $fc, string $date, string $fallbackRate): string
    {
        // Shared lock = the latest committed rows, not this transaction's older snapshot.
        $balanceFc = $this->sum($this->lines((int) $account->ledger_account_id, $date)->sharedLock(), 'jl.fc_debit - jl.fc_credit');
        $balance = $this->sum($this->lines((int) $account->ledger_account_id, $date)->sharedLock(), 'jl.debit - jl.credit');
        if (! Money::isPositive($balanceFc) || ! Money::isPositive($balance)) {
            return Money::mul($fc, $fallbackRate); // no cost to average (overdrawn or empty): use the typed rate
        }

        return Money::cmp($fc, $balanceFc) === 0 ? $balance : Money::share($balance, $fc, $balanceFc);
    }

    /** What one party owes (+) or is owed (−) on a control account, in PKR. */
    public function party(LedgerAccount $account, int $partyId, ?string $date = null): string
    {
        return $this->sum($this->lines($account, $date)->where('jl.party_id', $partyId), 'jl.debit - jl.credit');
    }

    /** Journal lines joined to their entry. */
    public function lines(LedgerAccount|int|null $account = null, ?string $to = null): Builder
    {
        return DB::table((new JournalLine)->getTable(), 'jl')
            ->join('journal_entries AS je', 'je.id', '=', 'jl.journal_entry_id')
            ->when($account, fn ($q) => $q->where('jl.ledger_account_id', $account instanceof LedgerAccount ? $account->id : $account))
            ->when($to, fn ($q) => $q->where('je.entry_date', '<=', $to));
    }

    private function sum(Builder $query, string $expression): string
    {
        return Money::of($query->selectRaw("COALESCE(SUM({$expression}), 0) AS s")->value('s'));
    }
}
