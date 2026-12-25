<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ReopenPeriodRequest;
use App\Http\Requests\Finance\StoreFiscalYearRequest;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\FiscalCalendarService;
use App\Services\Accounting\PeriodCloseService;

class FiscalYearController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:fiscal-periods.index')->only('index');
        $this->middleware('permission:fiscal-periods.lock')->only(['store', 'lock']);
        $this->middleware('permission:fiscal-periods.reopen')->only('reopen');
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

    public function lock(FiscalPeriod $fiscalPeriod, PeriodCloseService $close)
    {
        $close->lock($fiscalPeriod, auth()->user());

        return redirect()->route('fiscal-years.index')->with('success', "{$fiscalPeriod->name} is locked.");
    }

    public function reopen(ReopenPeriodRequest $request, FiscalPeriod $fiscalPeriod, PeriodCloseService $close)
    {
        $close->reopen($fiscalPeriod, $request->user(), $request->validated('reason'));

        return redirect()->route('fiscal-years.index')->with('success', "{$fiscalPeriod->name} is open again.");
    }
}
