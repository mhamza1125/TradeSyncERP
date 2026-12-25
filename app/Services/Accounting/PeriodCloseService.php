<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\CashCount;
use App\Models\FiscalPeriod;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The month-end checklist, and locking and reopening months. */
class PeriodCloseService
{
    public function __construct(
        private readonly BalanceService $balances,
        private readonly ControlAccounts $controls,
        private readonly AccountingSettings $settings,
    ) {}

    /** @return list<array{label: string, ok: bool, blocks: bool, details: list<string>}> */
    public function checklist(FiscalPeriod $period): array
    {
        $end = $period->end_date->toDateString();
        $drafts = $this->unposted($period);
        $unbalanced = $this->balances->lines(null, $end)->groupBy('je.id', 'je.number')->havingRaw('SUM(jl.debit) <> SUM(jl.credit)')->pluck('je.number')->all();
        $gaps = array_filter($this->controls->compare($end), fn ($r) => ! Money::isZero($r['gap']));
        $earlier = FiscalPeriod::query()->where('end_date', '<', $period->start_date)->where('status', 'Open')->orderBy('start_date')->pluck('name')->all();

        return [
            ['label' => 'The month has ended', 'ok' => $end < $this->settings->today(), 'blocks' => true, 'details' => []],
            ['label' => 'No drafts or approved documents are waiting to be posted', 'ok' => $drafts === [], 'blocks' => true, 'details' => $drafts],
            ['label' => 'The trial balance balances', 'ok' => $unbalanced === [], 'blocks' => true, 'details' => $unbalanced],
            ['label' => 'Control accounts agree with the customer, supplier and employee ledgers', 'ok' => $gaps === [], 'blocks' => true,
                'details' => array_values(array_map(fn ($r) => "{$r['name']}: books ".Money::format($r['book']).', documents '.Money::format($r['documents']), $gaps))],
            ['label' => 'Earlier months are locked', 'ok' => $earlier === [], 'blocks' => false, 'details' => $earlier],
        ];
    }

    /** Cash accounts to count: those that hold money or moved during the month. @return Collection<int, object{account: Account, book: string}> */
    public function cashToCount(FiscalPeriod $period): Collection
    {
        [$start, $end] = [$period->start_date->toDateString(), $period->end_date->toDateString()];

        return Account::query()->where('account_type', 'Cash')->whereNotNull('ledger_account_id')->orderBy('account_name')->get()
            ->map(fn ($a) => (object) ['account' => $a, 'book' => $this->balances->cash($a, $end)])
            ->filter(fn ($r) => ! Money::isZero($r->book) || $this->balances->lines((int) $r->account->ledger_account_id, $end)->where('je.entry_date', '>=', $start)->exists())->values();
    }

    /**
     * @param  array<int, ?string>  $counts  counted cash by account id
     * @param  array<int, ?string>  $notes
     */
    public function lock(FiscalPeriod $period, User $by, array $counts = [], array $notes = []): void
    {
        DB::transaction(function () use ($period, $by, $counts, $notes) {
            // Waits for postings already running in this month (they hold a shared lock on the row).
            $fresh = FiscalPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($fresh->isLocked()) {
                throw new AccountingException("{$fresh->name} is already locked.");
            }
            foreach ($this->checklist($fresh) as $check) {
                if ($check['blocks'] && ! $check['ok']) {
                    throw new AccountingException("{$fresh->name} can't be locked yet. Not done: {$check['label']}.".($check['details'] ? ' ('.implode(', ', array_slice($check['details'], 0, 5)).')' : ''));
                }
            }
            foreach ($this->cashToCount($fresh) as $row) {
                $counted = $counts[$row->account->id] ?? null;
                if ($counted === null || $counted === '') {
                    throw new AccountingException("Enter the counted cash of {$row->account->account_name}.");
                }
                $note = trim((string) ($notes[$row->account->id] ?? ''));
                if (Money::cmp($counted, $row->book) !== 0 && $note === '') {
                    throw new AccountingException("{$row->account->account_name}: the count is ".Money::format($counted).' but the books say '.Money::format($row->book).'. Post the missing entry, or explain the difference.');
                }
                CashCount::updateOrCreate(['fiscal_period_id' => $fresh->id, 'account_id' => $row->account->id],
                    ['book_balance' => $row->book, 'counted' => Money::of($counted), 'note' => $note ?: null, 'counted_by' => $by->id]);
            }
            $fresh->update(['status' => 'Locked', 'locked_by' => $by->id, 'locked_at' => now(), 'reopen_reason' => null]);
        });
    }

    public function reopen(FiscalPeriod $period, User $by, string $reason): void
    {
        DB::transaction(function () use ($period, $reason) {
            $fresh = FiscalPeriod::query()->with('year')->lockForUpdate()->findOrFail($period->id);
            if ($fresh->year->isClosed()) {
                throw new AccountingException("The financial year {$fresh->year->name} is closed. Reopen the year first.");
            }
            if (! $fresh->isLocked()) {
                throw new AccountingException("{$fresh->name} is not locked.");
            }
            $fresh->update(['status' => 'Open', 'locked_by' => null, 'locked_at' => null, 'reopen_reason' => $reason]);
        });
    }

    /** @return list<string> documents of the month that are neither posted nor cancelled */
    private function unposted(FiscalPeriod $period): array
    {
        $labels = [];
        foreach (DocumentWorkflow::DOCUMENTS as $config) {
            $labels = [...$labels, ...$config['model']::query()->whereIn('doc_status', ['Draft', 'Approved'])
                ->whereBetween($config['date'], [$period->start_date->toDateString(), $period->end_date->toDateString()])->orderBy('id')->limit(50)->get()->map(fn ($d) => $d->documentLabel())->all()];
        }

        return $labels;
    }
}
