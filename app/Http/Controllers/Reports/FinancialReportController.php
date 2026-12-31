<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportRequest;
use App\Models\Account;
use App\Models\Customer;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Services\Accounting\PostingPreview;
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

    /** Reports read from the journals alone, which can also be shown as if every draft were posted. */
    private const WITH_DRAFTS = ['trial-balance', 'profit-loss', 'balance-sheet', 'expenses', 'general-ledger', 'cash-book', 'day-book'];

    public function __construct()
    {
        $this->middleware('permission:finance-reports.index');
    }

    public function __invoke(ReportRequest $request, PostingPreview $preview)
    {
        $key = Str::after($request->route()->getName(), 'reports.');
        [$report, $waiting] = [null, null];
        if (! in_array($key, self::WITH_DRAFTS, true)) {
            $report = $this->build($key, $request);
        } elseif ($request->validated('drafts')) {
            $report = $this->withDrafts($key, $request);
        } else {
            $report = $this->build($key, $request);
            $waiting = $preview->countWaiting($request->to());
        }

        return $this->render($request, $report, $key, ['mayDraft' => in_array($key, self::WITH_DRAFTS, true), 'waiting' => $waiting, 'filters' => self::REPORTS[$key][1], 'title' => self::REPORTS[$key][0], 'options' => $this->options($key)]);
    }

    private function withDrafts(string $key, ReportRequest $request): ?Report
    {
        $preview = app(PostingPreview::class);

        return $preview->with($preview->waiting($request->to()), function () use ($key, $request, $preview) {
            $report = $this->build($key, $request);
            if (! $report) {
                return null;
            }
            $report->subtitle .= ' · including drafts, not final';
            $report->note($preview->count === 0 ? 'There are no drafts to include.' : "Includes {$preview->count} draft or approved ".Str::plural('document', $preview->count).' as if posted.'.($preview->count + count($preview->problems) >= PostingPreview::LIMIT ? ' Only the oldest '.PostingPreview::LIMIT.' are included.' : ''));
            foreach ($preview->problems as $p) {
                $report->note("Not included, {$p['document']}: {$p['problem']}");
            }
            foreach ($report->rows as &$row) { // opening an account keeps the drafts
                if ($row['url'] && Str::contains($row['url'], '/reports/')) {
                    $row['url'] .= '&drafts=1';
                }
            }

            return $report;
        });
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
