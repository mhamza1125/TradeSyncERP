<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\LockPeriodRequest;
use App\Http\Requests\Finance\ReopenPeriodRequest;
use App\Http\Requests\Finance\StoreFiscalYearRequest;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\FiscalCalendarService;
use App\Services\Accounting\PeriodCloseService;
use App\Services\Accounting\YearCloseService;

class FiscalYearController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:fiscal-periods.index')->only('index');
        $this->middleware('permission:fiscal-periods.lock')->only(['store', 'checklist', 'lock']);
        $this->middleware('permission:fiscal-periods.reopen')->only(['reopen', 'reopenYear']);
        $this->middleware('permission:fiscal-years.close')->only('closeYear');
    }

    public function index(AccountingSettings $settings)
    {
        $years = FiscalYear::query()->with('periods.lockedBy')->orderByDesc('start_date')->paginate(5);

        return view('finance.fiscal-years.index', ['years' => $years, 'today' => $settings->today()]);
    }

    public function store(StoreFiscalYearRequest $request, FiscalCalendarService $calendar)
    {
        $year = $calendar->ensureYearFor($request->validated('date'));

        return redirect()->route('fiscal-years.index')->with('success', "Financial year {$year->name} is ready.");
    }

    /** Month-end checklist with the cash count. */
    public function checklist(FiscalPeriod $fiscalPeriod, PeriodCloseService $close)
    {
        if ($fiscalPeriod->isLocked()) {
            return redirect()->route('fiscal-years.index')->with('error', "{$fiscalPeriod->name} is already locked.");
        }

        return view('finance.fiscal-years.close', ['period' => $fiscalPeriod, 'checks' => $close->checklist($fiscalPeriod), 'cash' => $close->cashToCount($fiscalPeriod)]);
    }

    public function lock(LockPeriodRequest $request, FiscalPeriod $fiscalPeriod, PeriodCloseService $close)
    {
        $close->lock($fiscalPeriod, $request->user(), $request->validated('counts') ?? [], $request->validated('notes') ?? []);

        return redirect()->route('fiscal-years.index')->with('success', "{$fiscalPeriod->name} is locked.");
    }

    public function reopen(ReopenPeriodRequest $request, FiscalPeriod $fiscalPeriod, PeriodCloseService $close)
    {
        $close->reopen($fiscalPeriod, $request->user(), $request->validated('reason'));

        return redirect()->route('fiscal-years.index')->with('success', "{$fiscalPeriod->name} is open again.");
    }

    public function closeYear(FiscalYear $fiscalYear, YearCloseService $close)
    {
        $close->close($fiscalYear, auth()->user());

        return redirect()->route('fiscal-years.index')->with('success', "{$fiscalYear->name} is closed. Its profit is now in retained earnings.");
    }

    public function reopenYear(ReopenPeriodRequest $request, FiscalYear $fiscalYear, YearCloseService $close)
    {
        $close->reopen($fiscalYear, $request->validated('reason'));

        return redirect()->route('fiscal-years.index')->with('success', "{$fiscalYear->name} is open again.");
    }
}
