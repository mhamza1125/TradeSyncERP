<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportRequest;
use App\Models\Customer;
use App\Models\Supplier;
use App\Services\Reports\PartyReports;
use App\Services\Reports\Report;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

/** Every financial report, on screen or as PDF or CSV. One permission covers them all. */
class FinancialReportController extends Controller
{
    /** route key => [title, filters] (reports.{key}) */
    public const REPORTS = [
        'customer-ledger' => ['Customer ledger', ['party', 'from', 'to']],
        'supplier-ledger' => ['Supplier ledger', ['party', 'from', 'to']],
        'receivables-ageing' => ['Receivables ageing', ['to']],
        'payables-ageing' => ['Payables ageing', ['to']],
    ];

    /** A PDF of a very long ledger would exhaust the server's memory: the CSV has no such limit. */
    private const PDF_ROWS = 3000;

    public function __construct()
    {
        $this->middleware('permission:finance-reports.index');
    }

    public function __invoke(ReportRequest $request)
    {
        $key = Str::after($request->route()->getName(), 'reports.');
        $report = $this->build($key, $request);
        $format = $request->validated('format');
        if ($report && $format === 'csv') {
            return response()->streamDownload(function () use ($report) {
                $out = fopen('php://output', 'w');
                $report->writeCsv($out);
                fclose($out);
            }, "{$key}-{$request->to()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        if ($report && $format === 'pdf') {
            if (count($report->rows) > self::PDF_ROWS) {
                return redirect()->route("reports.{$key}", $request->except('format'))->with('error', 'This report is too long for a PDF. Choose fewer days, or use CSV.');
            }

            return Pdf::loadView('exports.report-pdf', compact('report'))->setPaper('a4', count($report->columns) > 6 ? 'landscape' : 'portrait')
                ->setOption('isRemoteEnabled', false)->stream("{$key}-{$request->to()}.pdf");
        }

        return view('reports.finance.show', [
            'key' => $key, 'title' => self::REPORTS[$key][0], 'filters' => self::REPORTS[$key][1], 'report' => $report,
            'from' => $request->from(), 'to' => $request->to(), 'options' => $this->options($key),
        ]);
    }

    /** Null when something must be chosen first. */
    private function build(string $key, ReportRequest $r): ?Report
    {
        [$from, $to] = [$r->from(), $r->to()];
        $party = (int) $r->validated('party_id');

        return match ($key) {
            'customer-ledger', 'supplier-ledger' => $party ? app(PartyReports::class)->ledger(Str::before($key, '-'), $party, $from, $to) : null,
            'receivables-ageing' => app(PartyReports::class)->ageing('customer', $to),
            'payables-ageing' => app(PartyReports::class)->ageing('supplier', $to),
        };
    }

    /** Choices for the report's own filter. */
    private function options(string $key)
    {
        return match ($key) {
            'customer-ledger' => Customer::query()->withTrashed()->orderBy('customer_name')->get()->mapWithKeys(fn ($c) => [$c->id => $c->display_name]),
            'supplier-ledger' => Supplier::query()->withTrashed()->vendors()->orderBy('name')->pluck('name', 'id'),
            default => collect(),
        };
    }
}
