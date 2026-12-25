<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Closes a financial year: one entry moves its profit to retained earnings. Reopening reverses that entry. */
class YearCloseService
{
    public function __construct(
        private readonly PostingService $posting,
        private readonly BalanceService $balances,
        private readonly AccountingSettings $settings,
    ) {}

    public function close(FiscalYear $year, User $by): void
    {
        DB::transaction(function () use ($year, $by) {
            $year = FiscalYear::query()->lockForUpdate()->findOrFail($year->id);
            $periods = $year->periods()->lockForUpdate()->get();
            if ($year->isClosed()) {
                throw new AccountingException("{$year->name} is already closed.");
            }
            if ($open = $periods->first(fn ($p) => ! $p->isLocked())) {
                throw new AccountingException("Lock every month of {$year->name} first. {$open->name} is still open.");
            }
            if (FiscalYear::query()->where('end_date', '<', $year->start_date)->where('status', 'Open')->exists()) {
                throw new AccountingException('Close the earlier financial year first.');
            }
            $this->insideLastMonth($periods->last(), fn () => $this->postClosing($year));
            $year->update(['status' => 'Closed', 'closed_by' => $by->id, 'closed_at' => now()]);
        });
    }

    /** The year is open again with its last month unlocked. The closing entry is reversed on the same date, so the year's figures are as before. */
    public function reopen(FiscalYear $year, string $reason): void
    {
        DB::transaction(function () use ($year, $reason) {
            $year = FiscalYear::query()->lockForUpdate()->findOrFail($year->id);
            if (! $year->isClosed()) {
                throw new AccountingException("{$year->name} is not closed.");
            }
            if (FiscalYear::query()->where('start_date', '>', $year->end_date)->where('status', 'Closed')->exists()) {
                throw new AccountingException('A later financial year is closed. Reopen that one first.');
            }
            $year->update(['status' => 'Open', 'closed_by' => null, 'closed_at' => null]);
            $last = $year->periods()->lockForUpdate()->get()->last();
            $last->update(['status' => 'Open', 'locked_by' => null, 'locked_at' => null, 'reopen_reason' => $reason]);
            if ($entry = $this->closingEntry($year)) {
                $this->posting->reverse($entry, $year->end_date->toDateString(), $reason);
            }
        });
    }

    public function closingEntry(FiscalYear $year): ?JournalEntry
    {
        return JournalEntry::query()->where('type', JournalEntry::CLOSING)->where('source_type', $year->getMorphClass())->where('source_id', $year->id)
            ->whereNull('reversal_of_id')->whereDoesntHave('reversedBy')->first();
    }

    private function postClosing(FiscalYear $year): void
    {
        $end = $year->end_date->toDateString();
        $times = JournalEntry::query()->where('type', JournalEntry::CLOSING)->where('source_type', $year->getMorphClass())->where('source_id', $year->id)->whereNull('reversal_of_id')->count();
        $draft = new JournalDraft($end, JournalEntry::CLOSING, "year:{$year->id}:close:".($times + 1), "Closing entry of {$year->name}", $year, "CLOSE-{$year->name}");
        $draft->historical = true; // only so that accounts deactivated during the year can still be closed; no cash is involved
        $rows = $this->balances->lines(null, $end)->join('ledger_accounts AS a', 'a.id', '=', 'jl.ledger_account_id')->whereIn('a.type', LedgerAccount::PROFIT_TYPES)
            ->groupBy('a.id', 'a.code')->orderBy('a.code')->selectRaw('a.id, SUM(jl.debit - jl.credit) AS net')->pluck('net', 'id');
        $accounts = LedgerAccount::query()->findMany($rows->keys())->keyBy('id');
        foreach ($rows as $id => $net) {
            $draft->credit($accounts[$id], Money::of($net)); // a negative amount goes to the debit side
        }
        $draft->credit($this->settings->account('retained_earnings'), $draft->difference());
        if (count($draft->lines) > 1) {
            $this->posting->post($draft);
        }
    }

    /** The last month is locked; open it only for the closing entry. */
    private function insideLastMonth(FiscalPeriod $period, callable $do): void
    {
        FiscalPeriod::query()->whereKey($period->id)->update(['status' => 'Open']);
        $do();
        FiscalPeriod::query()->whereKey($period->id)->update(['status' => 'Locked']);
    }
}
