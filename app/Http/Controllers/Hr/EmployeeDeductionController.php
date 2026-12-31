<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\CancelEmployeeDeductionRequest;
use App\Http\Requests\Hr\StoreEmployeeDeductionRequest;
use App\Models\DeductionType;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Services\Accounting\AccountingSettings;
use App\Services\Payroll\DeductionService;
use Illuminate\Http\Request;

class EmployeeDeductionController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:employee-deductions.index')->only('index');
        $this->middleware('permission:employee-deductions.edit')->only(['store', 'cancel']);
    }

    public function index(Request $request, AccountingSettings $settings)
    {
        $live = fn ($q) => $q->whereHas('line.run', fn ($q) => $q->whereNotIn('doc_status', ['Cancelled', 'Reversed']));
        $deductions = EmployeeDeduction::query()->with(['employee', 'type', 'creator', 'components' => $live, 'components.line.run'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('state'), fn ($q, $s) => match ($s) {
                'cancelled' => $q->where('status', 'Cancelled'),
                'taken' => $q->taken(),
                default => $q->where('status', 'Active')->whereDoesntHave('components', $live),
            })->orderByDesc('incident_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('hr.deductions', ['deductions' => $deductions, 'today' => $settings->today(), 'types' => DeductionType::query()->where('is_active', true)->orderBy('name')->get(),
            'employees' => Employee::query()->orderBy('employee_name')->pluck('employee_name', 'id')]);
    }

    public function store(StoreEmployeeDeductionRequest $request, DeductionService $service)
    {
        $service->create($request->validated(), $request->user());

        return redirect()->route('employee-deductions.index')->with('success', 'Recorded. The next payroll calculated for this employee takes it.');
    }

    public function cancel(CancelEmployeeDeductionRequest $request, EmployeeDeduction $deduction, DeductionService $service)
    {
        $service->cancel($deduction, $request->validated('reason'), $request->user());

        return back()->with('success', 'Cancelled.');
    }
}
