<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;

/** One page listing every report, grouped; the sidebar links here instead of to sixteen reports. */
class ReportIndexController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:finance-reports.index|payroll.index');
    }

    public function __invoke()
    {
        $finance = FinancialReportController::REPORTS;
        $payroll = PayrollReportController::REPORTS;
        $pick = fn (array $all, array $keys, array $extra = []) => collect($keys)->mapWithKeys(fn ($k) => [$k => $all[$k][0]])->all() + $extra;

        $user = auth()->user();
        $groups = array_filter([
            $user->can('finance-reports.index') ? ['Financial statements', 'feather-pie-chart', 'Where the business stands and how it did.', $pick($finance, ['trial-balance', 'profit-loss', 'balance-sheet', 'expenses'])] : null,
            $user->can('finance-reports.index') ? ['Books and ledgers', 'feather-book-open', 'Every entry, by account, by day or by journal.', $pick($finance, ['general-ledger', 'cash-book', 'day-book', 'journals'])] : null,
            $user->can('finance-reports.index') ? ['Customers and suppliers', 'feather-users', 'What each party owes or is owed, and for how long.', $pick($finance, ['customer-ledger', 'supplier-ledger', 'receivables-ageing', 'payables-ageing'])] : null,
            $user->can('payroll.index') && $user->can('salary-figures.view') ? ['Payroll', 'feather-dollar-sign', 'Salaries, department cost and staff loans.', $pick($payroll, array_keys($payroll))] : null,
        ]);

        // The old cash book (before double-entry): read-only, reached only from here so the rest of
        // the app has no links into it. Kept until finance:convert has run (docs/GO-LIVE.md).
        $old = array_filter([
            'expenses.index' => $user->can('expenses.index') ? 'Old expenses' : null,
            'customer-payments.index' => $user->can('customer-payments.index') ? 'Old customer payments' : null,
            'salary.index' => $user->can('salary.index') && $user->can('salary-figures.view') ? 'Old salary sheets' : null,
        ]);

        return view('reports.index', ['groups' => $groups, 'journals' => $user->can('journals.index'), 'old' => $old]);
    }
}
