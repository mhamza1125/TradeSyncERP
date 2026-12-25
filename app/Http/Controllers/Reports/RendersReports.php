<?php

namespace App\Http\Controllers\Reports;

use App\Http\Requests\Reports\ReportRequest;
use App\Services\Reports\Report;
use Barryvdh\DomPDF\Facade\Pdf;

/** One Report on screen, as PDF or as CSV. */
trait RendersReports
{
    private function render(ReportRequest $request, ?Report $report, string $key, array $data)
    {
        // A PDF of a very long report would exhaust the server's memory: the CSV has no such limit.
        [$pdfRows, $screenRows] = [3000, 2000];
        $format = $request->validated('format');
        if ($report && $format === 'csv') {
            return response()->streamDownload(function () use ($report) {
                $out = fopen('php://output', 'w');
                $report->writeCsv($out);
                fclose($out);
            }, "{$key}-{$request->to()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        if ($report && $format === 'pdf') {
            if (count($report->rows) > $pdfRows) {
                return redirect()->route("reports.{$key}", $request->except('format'))->with('error', 'This report is too long for a PDF. Choose fewer days, or use CSV.');
            }

            return Pdf::loadView('exports.report-pdf', compact('report'))->setPaper('a4', count($report->columns) > 6 ? 'landscape' : 'portrait')
                ->setOption('isRemoteEnabled', false)->stream("{$key}-{$request->to()}.pdf");
        }

        return view('reports.finance.show', $data + ['key' => $key, 'report' => $report, 'rows' => array_slice($report->rows ?? [], 0, $screenRows), 'from' => $request->from(), 'to' => $request->to()]);
    }
}
