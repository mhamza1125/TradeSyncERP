<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\SalaryRun;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Salary sheets made before payroll, read-only. New salaries are payroll runs (Payroll\PayrollController). */
class SalaryRunController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:salary.index');
        $this->middleware('permission:salary-figures.view');
    }

    public function index()
    {
        $runs = SalaryRun::with(['account', 'processedBy'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('finance.salary.index', compact('runs'));
    }

    public function show(SalaryRun $salaryRun)
    {
        $salaryRun->load(['lines.employee', 'account', 'processedBy', 'transaction']);

        return view('finance.salary.show', compact('salaryRun'));
    }

    public function exportListPdf(Request $request)
    {
        $salaryRuns = SalaryRun::with(['account'])
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->withCount('lines')
            ->orderByDesc('month')
            ->get();

        $pdf = Pdf::loadView('exports.salary-runs-list-pdf', compact('salaryRuns'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream('SalaryRuns-'.now()->format('Y-m-d').'.pdf');
    }

    public function exportPdf(SalaryRun $salaryRun)
    {
        $salaryRun->load(['lines.employee', 'lines.lineAllowances.allowanceType', 'account', 'processedBy']);

        $pdf = Pdf::loadView('exports.salary-run-pdf', compact('salaryRun'))
            ->setPaper('a4', 'landscape')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream("SalaryRun-{$salaryRun->month}.pdf");
    }
}
