<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportRequest;
use App\Models\Account;
use App\Models\Customer;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Services\Reports\LedgerReports;
use App\Services\Reports\PartyReports;
use App\Services\Reports\Report;
use App\Services\Reports\StatementReports;
use Illuminate\Support\Str;

/** Every financial report, on screen or as PDF or CSV. One permission covers them all. */
class FinancialReportController extends Controller
{
    use RendersReports;

    /** route key => [title, filters] (reports.{key}) */
    public const REPORTS = [
        'trial-balance' => ['Trial balance', ['from', 'to', 'level']],
        'profit-loss' => ['Profit and loss', ['from', 'to', 'level']],
        'balance-sheet' => ['Balance sheet', ['to', 'level']],
        'expenses' => ['Expenses by account', ['from', 'to', 'level']],
        'general-ledger' => ['General ledger', ['ledger', 'from', 'to']],
        'cash-book' => ['Cash and bank book', ['cash', 'from', 'to']],
        'day-book' => ['Day book', ['from', 'to']],
        'journals' => ['Journal listing', ['from', 'to']],
        'customer-ledger' => ['Customer ledger', ['party', 'from', 'to']],
        'supplier-ledger' => ['Supplier ledger', ['party', 'from', 'to']],
        'receivables-ageing' => ['Receivables ageing', ['to']],
        'payables-ageing' => ['Payables ageing', ['to']],
    ];

    public function __construct()
    {
        $this->middleware('permission:finance-reports.index');
    }

    public function __invoke(ReportRequest $request)
    {
        $key = Str::after($request->route()->getName(), 'reports.');
        $report = $this->build($key, $request);

        return $this->render($request, $report, $key, ['filters' => self::REPORTS[$key][1], 'title' => self::REPORTS[$key][0], 'options' => $this->options($key)]);
    }

    /** Null when something must be chosen first. */
    private function build(string $key, ReportRequest $r): ?Report
    {
        [$from, $to] = [$r->from(), $r->to()];
        $level = (int) ($r->validated('level') ?? 9);
        $party = (int) $r->validated('party_id');

        return match ($key) {
            'trial-balance' => app(StatementReports::class)->trialBalance($from, $to, $level),
            'profit-loss' => app(StatementReports::class)->profitLoss($from, $to, $level),
            'balance-sheet' => app(StatementReports::class)->balanceSheet($to, $level),
            'expenses' => app(StatementReports::class)->expenses($from, $to, $level),
            'general-ledger' => $this->ledger($r, $from, $to),
            'cash-book' => ($a = Account::query()->whereNotNull('ledger_account_id')->find((int) $r->validated('account_id'))) ? app(LedgerReports::class)->cashBook($a, $from, $to) : null,
            'day-book' => app(LedgerReports::class)->dayBook($from, $to),
            'journals' => app(LedgerReports::class)->journals($from, $to),
            'customer-ledger', 'supplier-ledger' => $party ? app(PartyReports::class)->ledger(Str::before($key, '-'), $party, $from, $to) : null,
            'receivables-ageing' => app(PartyReports::class)->ageing('customer', $to),
            'payables-ageing' => app(PartyReports::class)->ageing('supplier', $to),
        };
    }

    /** Accounts kept per employee (loans, advances, salaries payable) need the salary permission. */
    private function ledger(ReportRequest $r, string $from, string $to): ?Report
    {
        $account = LedgerAccount::query()->where('is_group', false)->find((int) $r->validated('ledger_account_id'));
        abort_if($account?->party_type === 'employee' && ! $r->user()->can('salary-figures.view'), 403);

        return $account ? app(LedgerReports::class)->generalLedger($account, $from, $to) : null;
    }

    /** Choices for the report's own filter. */
    private function options(string $key)
    {
        return match ($key) {
            'general-ledger' => LedgerAccount::query()->where('is_group', false)->when(! auth()->user()->can('salary-figures.view'), fn ($q) => $q->where(fn ($q) => $q->whereNull('party_type')->orWhere('party_type', '<>', 'employee')))
                ->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label]),
            'cash-book' => Account::query()->whereNotNull('ledger_account_id')->orderBy('account_name')->pluck('account_name', 'id'),
            'customer-ledger' => Customer::query()->withTrashed()->orderBy('customer_name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->display_name]),
            'supplier-ledger' => Supplier::query()->withTrashed()->vendors()->orderBy('name')->pluck('name', 'id'),
            default => collect(),
        };
    }
}
