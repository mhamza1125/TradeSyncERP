<?php

namespace App\Services\Reports;

use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\FiscalCalendarService;
use App\Services\Accounting\Money;
use Illuminate\Support\Collection;

/** Trial balance, profit and loss, balance sheet and expenses by account. Account groups show the sum of what is under them. */
class StatementReports
{
    private Collection $accounts;

    public function __construct(private readonly BalanceService $balances, private readonly FiscalCalendarService $calendar)
    {
        $this->accounts = LedgerAccount::query()->orderBy('code')->get();
    }

    public function trialBalance(string $from, string $to, int $level = 9): Report
    {
        $report = new Report('Trial balance', Period::text($from, $to), [
            'account' => ['Account', 'text'], 'opening_debit' => ['Opening debit', 'money'], 'opening_credit' => ['Opening credit', 'money'],
            'debit' => ['Debit', 'money'], 'credit' => ['Credit', 'money'], 'closing_debit' => ['Closing debit', 'money'], 'closing_credit' => ['Closing credit', 'money'],
        ]);
        $values = [];
        foreach ($this->balances->lines(null, $to)->groupBy('jl.ledger_account_id')->selectRaw('jl.ledger_account_id AS id,
            SUM(CASE WHEN je.entry_date < ? THEN jl.debit - jl.credit ELSE 0 END) AS opening,
            SUM(CASE WHEN je.entry_date >= ? THEN jl.debit ELSE 0 END) AS debit,
            SUM(CASE WHEN je.entry_date >= ? THEN jl.credit ELSE 0 END) AS credit', [$from, $from, $from])->get() as $r) {
            $closing = Money::add($r->opening, Money::sub($r->debit, $r->credit));
            $values[$r->id] = ['opening_debit' => Money::max($r->opening, '0'), 'opening_credit' => Money::max(Money::neg($r->opening), '0'), 'debit' => Money::of($r->debit),
                'credit' => Money::of($r->credit), 'closing_debit' => Money::max($closing, '0'), 'closing_credit' => Money::max(Money::neg($closing), '0')];
        }
        $total = $this->tree($report, LedgerAccount::TYPES, $values, $from, $to, $level, array_slice(array_keys($report->columns), 1));
        $report->row(['account' => 'Total'] + $total, 'total');
        $agrees = $total['opening_debit'] === $total['opening_credit'] && $total['debit'] === $total['credit'] && $total['closing_debit'] === $total['closing_credit'];
        $report->note($agrees ? 'Debits and credits agree.' : 'Debits and credits do not agree. Tell your support person before closing the month.', ! $agrees);
        if (FiscalYear::query()->where('status', 'Closed')->whereBetween('end_date', [$from, $to])->exists()) {
            $report->note('These dates include a year-end closing entry, so income and expenses of that year end at zero here. The profit and loss report shows them.');
        }

        return $report;
    }

    /** Closing entries are left out, so a closed year still shows its income and expenses. */
    public function profitLoss(string $from, string $to, int $level = 9): Report
    {
        $report = new Report('Profit and loss', Period::text($from, $to), ['account' => ['Account', 'text'], 'amount' => ['PKR', 'money']]);
        $values = $this->profitLines($from, $to);
        $totals = [];
        foreach (LedgerAccount::PROFIT_TYPES as $type) {
            $signed = $type === 'Income' ? array_map(fn ($v) => ['amount' => Money::neg($v['amount'])], $values) : $values;
            $totals[$type] = $this->tree($report, [$type], $signed, $from, $to, $level, ['amount'])['amount'];
            $report->row(['account' => 'Total '.($type === 'Income' ? 'income' : 'expenses'), 'amount' => $totals[$type]], 'total');
        }
        $net = Money::sub($totals['Income'], $totals['Expense']);

        return $report->row(['account' => Money::isNegative($net) ? 'Net loss' : 'Net profit', 'amount' => $net], 'total');
    }

    public function balanceSheet(string $on, int $level = 9): Report
    {
        $report = new Report('Balance sheet', 'On '.date('d M Y', strtotime($on)), ['account' => ['Account', 'text'], 'amount' => ['PKR', 'money']]);
        $yearStart = $this->calendar->yearStart($on);
        $values = $this->balances->lines(null, $on)->groupBy('jl.ledger_account_id')->selectRaw('jl.ledger_account_id AS id, SUM(jl.debit - jl.credit) AS amount')
            ->pluck('amount', 'id')->map(fn ($v) => ['amount' => Money::of($v)])->all();
        $assets = $this->tree($report, ['Asset'], $values, $yearStart, $on, $level, ['amount'])['amount'];
        $report->row(['account' => 'Total assets', 'amount' => $assets], 'total');

        $credit = array_map(fn ($v) => ['amount' => Money::neg($v['amount'])], $values);
        $liabilities = $this->tree($report, ['Liability'], $credit, $yearStart, $on, $level, ['amount'])['amount'];
        $report->row(['account' => 'Total liabilities', 'amount' => $liabilities], 'total');
        $equity = $this->tree($report, ['Equity'], $credit, $yearStart, $on, $level, ['amount'])['amount'];
        // Profit that no year-end closing has moved to retained earnings yet.
        $profit = fn (?string $from, string $to) => Money::neg(Money::of($this->balances->lines(null, $to)->join('ledger_accounts AS a', 'a.id', '=', 'jl.ledger_account_id')
            ->whereIn('a.type', LedgerAccount::PROFIT_TYPES)->when($from, fn ($q) => $q->where('je.entry_date', '>=', $from))->selectRaw('COALESCE(SUM(jl.debit - jl.credit), 0) AS s')->value('s')));
        $earlier = $profit(null, date('Y-m-d', strtotime("{$yearStart} -1 day")));
        $current = $profit($yearStart, $on);
        if (! Money::isZero($earlier)) {
            $report->row(['account' => 'Profit of earlier years, not closed yet', 'amount' => $earlier], level: 1);
        }
        $report->row(['account' => 'Profit for the year so far', 'amount' => $current], url: route('reports.profit-loss', ['from' => $yearStart, 'to' => $on]), level: 1);
        $equity = Money::add($equity, $earlier, $current);
        $report->row(['account' => 'Total equity', 'amount' => $equity], 'total');
        $sum = Money::add($liabilities, $equity);
        $report->row(['account' => 'Total liabilities and equity', 'amount' => $sum], 'total');
        $gap = Money::sub($assets, $sum);

        return $report->note(Money::isZero($gap) ? 'Assets equal liabilities plus equity.' : 'Assets differ from liabilities plus equity by '.Money::format($gap).'.', ! Money::isZero($gap));
    }

    /** One column per month, for up to twelve months. */
    public function expenses(string $from, string $to, int $level = 9): Report
    {
        $months = [];
        for ($m = strtotime(date('Y-m-01', strtotime($from))); $m <= strtotime($to); $m = strtotime('+1 month', $m)) {
            $months['m'.date('Ym', $m)] = date('M y', $m);
        }
        $months = count($months) <= 12 ? $months : [];
        $report = new Report('Expenses by account', Period::text($from, $to), ['account' => ['Account', 'text']] + array_map(fn ($m) => [$m, 'money'], $months) + ['total' => ['Total', 'money']]);
        $keys = array_slice(array_keys($report->columns), 1);
        $values = [];
        foreach ($this->profitQuery($from, $to)->where('a.type', 'Expense')->groupBy('jl.ledger_account_id')->groupByRaw("DATE_FORMAT(je.entry_date, '%Y%m')")
            ->selectRaw("jl.ledger_account_id AS id, DATE_FORMAT(je.entry_date, '%Y%m') AS month, SUM(jl.debit - jl.credit) AS amount")->get() as $r) {
            $values[$r->id] ??= array_fill_keys($keys, '0.00');
            foreach (array_filter(["m{$r->month}", 'total'], fn ($k) => in_array($k, $keys, true)) as $key) {
                $values[$r->id][$key] = Money::add($values[$r->id][$key], $r->amount);
            }
        }

        return $report->row(['account' => 'Total expenses'] + $this->tree($report, ['Expense'], $values, $from, $to, $level, $keys), 'total');
    }

    /** @return array<int, array{amount: string}> debits − credits of income and expense accounts */
    private function profitLines(string $from, string $to): array
    {
        return $this->profitQuery($from, $to)->groupBy('jl.ledger_account_id')->selectRaw('jl.ledger_account_id AS id, SUM(jl.debit - jl.credit) AS amount')
            ->pluck('amount', 'id')->map(fn ($v) => ['amount' => Money::of($v)])->all();
    }

    private function profitQuery(string $from, string $to)
    {
        return $this->balances->lines(null, $to)->join('ledger_accounts AS a', 'a.id', '=', 'jl.ledger_account_id')
            ->whereIn('a.type', LedgerAccount::PROFIT_TYPES)->where('je.entry_date', '>=', $from)->where('je.type', '<>', JournalEntry::CLOSING);
    }

    /**
     * Add the accounts of $types to the report, groups above their accounts, and return the column totals.
     * Accounts without any figure are left out.
     *
     * @param  array<int, array<string, string>>  $values  by account id
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function tree(Report $report, array $types, array $values, string $from, string $to, int $maxLevel, array $keys): array
    {
        $children = $this->accounts->whereIn('type', $types)->groupBy(fn ($a) => $a->parent_id ?? 0);
        $total = array_fill_keys($keys, '0.00');
        $mayOpen = fn (LedgerAccount $a) => $a->party_type !== 'employee' || auth()->user()?->can('salary-figures.view');
        $walk = function (int $parent, int $level) use (&$walk, $children, $report, $values, $from, $to, $maxLevel, $keys, $mayOpen): array {
            $sum = array_fill_keys($keys, '0.00');
            foreach ($children[$parent] ?? [] as $account) {
                $index = count($report->rows);
                if ($account->is_group) {
                    $own = $walk($account->id, $level + 1);
                } else {
                    $own = $values[$account->id] ?? array_fill_keys($keys, '0.00');
                }
                foreach ($keys as $key) {
                    $sum[$key] = Money::add($sum[$key], $own[$key]);
                }
                $empty = collect($own)->every(fn ($v) => Money::isZero($v));
                if ($empty || $level >= $maxLevel) {
                    continue;
                }
                $row = ['cells' => ['account' => $account->label] + $own, 'style' => $account->is_group ? 'group' : null, 'level' => $level,
                    'url' => $account->is_group || ! $mayOpen($account) ? null : route('reports.general-ledger', ['ledger_account_id' => $account->id, 'from' => $from, 'to' => $to])];
                array_splice($report->rows, $index, 0, [$row]); // a group stands above the accounts already added
            }

            return $sum;
        };
        foreach ($walk(0, 0) as $key => $value) {
            $total[$key] = Money::add($total[$key], $value);
        }

        return $total;
    }
}
