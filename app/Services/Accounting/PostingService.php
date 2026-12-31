<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Services\NumberSequenceService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The only place that creates journals (docs/FINANCE_RULES.md). Every posting is checked here:
 * debits = credits, accounts active and lowest-level, period open, party on control accounts,
 * currency of cash/bank accounts, no double posting, and cash never below its limit on the
 * posting date or on any later date.
 */
class PostingService
{
    /** True while the old cash book is copied: history is taken as it was, and problems are reported instead of refused. */
    private bool $converting = false;

    public function __construct(
        private readonly AccountingSettings $settings,
        private readonly FiscalCalendarService $calendar,
        private readonly BalanceService $balances,
        private readonly NumberSequenceService $numbers,
    ) {}

    /** Used by LegacyConverter only. */
    public function converting(callable $do): void
    {
        $this->converting = true;
        try {
            $do();
        } finally {
            $this->converting = false;
        }
    }

    public function post(JournalDraft $draft): JournalEntry
    {
        $draft->historical = $draft->historical || $this->converting;

        return DB::transaction(function () use ($draft) {
            $period = $this->openPeriod($draft);
            $lines = $this->checkedLines($draft);
            $cash = $this->lockCashAccounts($lines);
            $this->checkCashCurrencies($lines, $cash);

            try {
                $entry = JournalEntry::create([
                    'number' => $this->nextNumber($draft->date),
                    'entry_date' => $draft->date,
                    'fiscal_period_id' => $period->id,
                    'type' => $draft->type,
                    'posting_key' => $draft->key,
                    'source_type' => $draft->source?->getMorphClass(),
                    'source_id' => $draft->source?->getKey(),
                    'reference' => $draft->reference,
                    'narration' => $draft->narration === null ? null : mb_substr($draft->narration, 0, 1000),
                    'is_converted' => $this->converting,
                    'reversal_of_id' => $draft->reversalOfId,
                    'created_by' => auth()->id(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new AccountingException('This has already been posted.');
            }

            $now = now();
            JournalLine::query()->insert(array_map(fn ($line, $i) => [
                'journal_entry_id' => $entry->id, 'line_no' => $i + 1, 'ledger_account_id' => $line['account']->id,
                'created_at' => $now, 'updated_at' => $now,
            ] + array_diff_key($line, ['account' => 1]), $lines, array_keys($lines)));

            if (! $draft->historical) {
                $this->checkCashLimits($lines, $cash, $draft->date);
            }

            return $entry;
        });
    }

    /** Undo a posted entry with an equal and opposite entry on $date. The original stays as it was. */
    public function reverse(JournalEntry $entry, string $date, string $reason): JournalEntry
    {
        return DB::transaction(function () use ($entry, $date, $reason) {
            $entry = JournalEntry::query()->with('lines.ledgerAccount')->lockForUpdate()->findOrFail($entry->id);
            if ($entry->reversal_of_id) {
                throw new AccountingException('A reversal can\'t be reversed. Enter the document again.');
            }
            if ($entry->reversedBy()->exists()) {
                throw new AccountingException("{$entry->number} has already been reversed.");
            }
            if ($date < $entry->entry_date->toDateString()) {
                throw new AccountingException('The reversal date can\'t be before the date of the original entry ('.$entry->entry_date->format('d M Y').').');
            }

            $draft = new JournalDraft($date, $entry->type === JournalEntry::CLOSING ? JournalEntry::CLOSING : 'REVERSAL', "journal:{$entry->id}:reverse", "Reversal of {$entry->number}: {$reason}", $entry->source, $entry->reference);
            $draft->reversalOfId = $entry->id;
            foreach ($entry->lines as $line) {
                $isDebit = Money::isPositive($line->debit) || Money::isPositive($line->fc_debit);
                $draft->line($isDebit ? 'credit' : 'debit', $line->ledgerAccount, $isDebit ? $line->debit : $line->credit, [
                    'currency' => $line->currency, 'fc' => $isDebit ? $line->fc_debit : $line->fc_credit, 'rate' => $line->exchange_rate,
                    'party_type' => $line->party_type, 'party_id' => $line->party_id, 'description' => $line->description,
                ]);
            }

            return $this->post($draft);
        });
    }

    /**
     * Remove journals for good: only for VoucherCleanup, while testing. Locked months and the cash limits still count.
     *
     * @param  list<int>  $ids  reversals before the entries they reverse
     */
    public function erase(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $entries = JournalEntry::query()->with(['period' => fn ($q) => $q->sharedLock()])->lockForUpdate()->findMany($ids);
        foreach ($entries as $entry) {
            if ($entry->period->isLocked()) {
                throw new AccountingException("The period {$entry->period->name} is locked.");
            }
        }
        $cash = Account::query()->whereIn('ledger_account_id', JournalLine::query()->whereIn('journal_entry_id', $ids)->select('ledger_account_id'))->orderBy('id')->lockForUpdate()->get();
        DB::table('journal_lines')->whereIn('journal_entry_id', $ids)->delete();
        foreach ($ids as $id) {
            DB::table('journal_entries')->where('id', $id)->delete();
        }
        $from = $entries->min(fn ($e) => $e->entry_date->toDateString());
        foreach ($cash as $account) {
            [$lowest, $on] = $this->balances->lowestFrom($account, $from);
            if (Money::isNegative(Money::add($lowest, $account->account_type === 'Bank' ? $account->overdraft_limit : '0'))) {
                throw new AccountingException("{$account->account_name} would be {$account->currency} ".Money::format($lowest).' on '.date('d M Y', strtotime($on)).'. Delete the payments made with this money first.');
            }
        }
    }

    private function openPeriod(JournalDraft $draft): FiscalPeriod
    {
        if ($draft->date > $this->settings->today()) {
            throw new AccountingException('The date '.date('d M Y', strtotime($draft->date)).' is in the future. Posting dates can\'t be later than today.');
        }
        // Shared lock: a month can't be locked while an entry is being posted into it.
        $period = $this->calendar->periodFor($draft->date, lock: true);
        if ($period->isLocked()) {
            throw new AccountingException("The period {$period->name} is locked, so nothing can be posted into it.");
        }

        return $period;
    }

    /** @return list<array<string, mixed>> */
    private function checkedLines(JournalDraft $draft): array
    {
        if (count($draft->lines) < 2) {
            throw new AccountingException('A journal needs at least two lines with an amount.');
        }
        if (! Money::isZero($draft->difference())) {
            throw new AccountingException('Debits and credits don\'t agree: the difference is '.Money::format($draft->difference()).'.');
        }

        // Fresh copies: the account may have been deactivated or turned into a group since it was loaded.
        $accounts = LedgerAccount::query()->findMany(array_map(fn ($l) => $l['account']->id, $draft->lines))->keyBy('id');
        $base = $this->settings->baseCurrency();
        $lines = [];
        foreach ($draft->lines as $line) {
            $account = $accounts[$line['account']->id] ?? throw new AccountingException('An account on this entry no longer exists.');
            if ($account->is_group) {
                throw new AccountingException("{$account->label} is a group. Choose one of the accounts under it.");
            }
            // A reversal must stay possible after an account is deactivated.
            if (! $account->is_active && ! $draft->reversalOfId && ! $draft->historical) {
                throw new AccountingException("{$account->label} is inactive and can't be used.");
            }
            foreach (['debit', 'credit', 'fc_debit', 'fc_credit'] as $side) {
                if (Money::isNegative($line[$side])) {
                    throw new AccountingException("{$account->label} has a negative amount.");
                }
            }
            if ($account->party_type !== null && ($line['party_type'] !== $account->party_type || ! $line['party_id'])) {
                throw new AccountingException("{$account->label} needs a {$account->party_type} on every line.");
            }
            if (($line['party_type'] === null) !== ($line['party_id'] === null)) {
                throw new AccountingException('A line has a party type without a party.');
            }
            $line['currency'] ??= $base;
            if ($line['currency'] === $base) {
                $line['exchange_rate'] = '1';
                if (Money::cmp($line['debit'], $line['fc_debit']) !== 0 || Money::cmp($line['credit'], $line['fc_credit']) !== 0) {
                    throw new AccountingException("A {$base} line must have the same amount in both columns.");
                }
            } elseif (bccomp(Money::raw($line['exchange_rate']), '0', 6) <= 0) {
                throw new AccountingException("The {$line['currency']} line on {$account->label} has no exchange rate.");
            }
            $line['account'] = $account;
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Lock the cash/bank accounts on the entry, always in id order, so simultaneous payments queue up.
     *
     * @return array<int, Account> by ledger account id
     */
    private function lockCashAccounts(array $lines): array
    {
        $ids = array_unique(array_map(fn ($l) => $l['account']->id, $lines));

        return Account::query()->whereIn('ledger_account_id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('ledger_account_id')->all();
    }

    private function checkCashCurrencies(array $lines, array $cash): void
    {
        foreach ($lines as $line) {
            $account = $cash[$line['account']->id] ?? null;
            if ($account && $account->currency !== $line['currency']) {
                throw new AccountingException("{$account->account_name} is a {$account->currency} account: {$line['currency']} can't be recorded in it at face value.");
            }
        }
    }

    private function checkCashLimits(array $lines, array $cash, string $date): void
    {
        foreach ($cash as $ledgerId => $account) {
            $net = Money::sum(array_map(fn ($l) => $l['account']->id === $ledgerId ? Money::sub($l['fc_debit'], $l['fc_credit']) : '0', $lines));
            if (! Money::isNegative($net)) {
                continue; // money in can't create a shortage
            }
            // Cash can never be overdrawn; a bank account may have an agreed limit.
            $limit = $account->account_type === 'Bank' ? Money::of($account->overdraft_limit) : '0.00';
            [$lowest, $on] = $this->balances->lowestFrom($account, $date);
            if (Money::isNegative(Money::add($lowest, $limit))) {
                $available = Money::max(Money::add($lowest, $limit, Money::neg($net)), '0');
                throw new AccountingException("Not enough money in {$account->account_name}: its balance would be "
                    .$account->currency.' '.Money::format($lowest).' on '.date('d M Y', strtotime($on)).'. Available: '
                    .$account->currency.' '.Money::format($available).'.');
            }
        }
    }

    private function nextNumber(string $date): string
    {
        return $this->numbers->document('JE', 'journal', $date);
    }
}
