<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\StoreEmployeeRequest;
use App\Http\Requests\Masters\UpdateEmployeeRequest;
use App\Models\AllowanceType;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Services\Accounting\AccountingSettings;
use App\Services\Hr\LeaveService;
use App\Services\Payroll\LoanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:employees.index')->only(['index', 'show', 'exportPdf', 'exportSinglePdf']);
        $this->middleware('permission:employees.create')->only(['create', 'store']);
        $this->middleware('permission:employees.edit')->only(['edit', 'update']);
        $this->middleware('permission:employees.delete')->only('destroy');
    }

    public function index(Request $request)
    {
        $employees = Employee::query()->with('currentSalary')
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('employee_name', 'like', "%{$s}%")
                ->orWhere('department', 'like', "%{$s}%")))
            ->when($request->status !== null && $request->status !== '', fn ($q) => $q->where('status', $request->status))
            ->when($request->employee_type, fn ($q, $type) => $q->where('employee_type', $type))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('masters.employees.index', compact('employees'));
    }

    public function create()
    {
        return view('masters.employees.create', $this->lists());
    }

    public function store(StoreEmployeeRequest $request)
    {
        return DB::transaction(function () use ($request) {
            $employee = Employee::create($request->validated());

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'employee' => $employee]);
            }

            return redirect()->route('masters.employees.show', $employee)
                ->with('success', 'Employee created. Now add their salary.');
        });
    }

    public function show(Employee $employee, LeaveService $leaves, LoanService $loans, AccountingSettings $settings)
    {
        $employee->load('attachments');

        // Salary figures only for those who may see them.
        $mayView = auth()->user()->can('salary-figures.view');
        $salaryHistory = $mayView ? $employee->salaryRunLines()->with('salaryRun')->orderByDesc('id')->get() : collect();
        $salaries = $mayView ? $employee->salaries()->with('allowances.type', 'creator')->get() : collect();
        $employeeLoans = $mayView ? $employee->loans()->with('voucher')->latest('loan_date')->latest('id')->get() : collect();
        $loanBalances = $loans->balances($employeeLoans->pluck('id')->all());
        $payrollLines = $mayView ? $employee->payrollLines()->whereHas('run', fn ($q) => $q->where('doc_status', 'Posted'))->with('run')->latest('id')->limit(24)->get() : collect();
        $balances = $leaves->balances($employee, $settings->today());
        $allowanceTypes = AllowanceType::active()->orderBy('name')->pluck('name', 'id');

        return view('masters.employees.show', compact('employee', 'mayView', 'salaryHistory', 'salaries', 'balances', 'allowanceTypes', 'employeeLoans', 'loanBalances', 'payrollLines'));
    }

    public function edit(Employee $employee)
    {
        return view('masters.employees.edit', compact('employee') + $this->lists($employee));
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee)
    {
        return DB::transaction(function () use ($request, $employee) {
            // The same lock as payroll, so a payroll can't be approved while the dates change.
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $employee->update($request->validated());

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'employee' => $employee]);
            }

            return redirect()->route('masters.employees.index')
                ->with('success', 'Employee updated successfully.');
        });
    }

    public function exportPdf(Request $request)
    {
        $employees = Employee::query()->with('currentSalary')
            ->when($request->search, fn ($q, $s) => $q->where('employee_name', 'like', "%{$s}%"))
            ->when($request->status !== null && $request->status !== '', fn ($q) => $q->where('status', $request->status))
            ->orderBy('employee_name')
            ->get();

        $pdf = Pdf::loadView('exports.employees-list-pdf', compact('employees'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream('Employees-'.now()->format('Y-m-d').'.pdf');
    }

    public function exportSinglePdf(Employee $employee)
    {
        $salaryHistory = auth()->user()->can('salary-figures.view') ? $employee->salaryRunLines()->with('salaryRun')->orderByDesc('id')->get() : collect();

        $pdf = Pdf::loadView('exports.employee-profile-pdf', compact('employee', 'salaryHistory'))
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->stream("Employee-{$employee->employee_name}.pdf");
    }

    public function destroy(Employee $employee)
    {
        DB::transaction(fn () => Employee::query()->lockForUpdate()->findOrFail($employee->id)->delete());

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('masters.employees.index')
            ->with('success', 'Employee removed successfully.');
    }

    /** Active choices, plus the one the employee already has. */
    private function lists(?Employee $employee = null): array
    {
        $active = fn (string $model, ?int $current) => $model::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $current))->orderBy('name')->pluck('name', 'id');

        return ['departments' => $active(Department::class, $employee?->department_id), 'designations' => $active(Designation::class, $employee?->designation_id)];
    }
}
