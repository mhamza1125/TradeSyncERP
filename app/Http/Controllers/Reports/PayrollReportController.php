<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\PayrollReportRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Services\Reports\PayrollReports;
use Illuminate\Support\Str;

class PayrollReportController extends Controller
{
    use RendersReports;

    /** route key => [title, filters] (reports.{key}) */
    public const REPORTS = [
        'salary-sheet' => ['Salary sheet', ['employee', 'department', 'from', 'to']],
        'department-cost' => ['Department cost', ['from', 'to']],
        'loan-ledger' => ['Loan and advance ledger', ['employee', 'from', 'to']],
    ];

    public function __construct()
    {
        $this->middleware('permission:payroll.index');
        $this->middleware('permission:salary-figures.view');
    }

    public function __invoke(PayrollReportRequest $request, PayrollReports $reports)
    {
        $key = Str::after($request->route()->getName(), 'reports.');
        [$from, $to] = [$request->from(), $request->to()];
        [$employee, $department] = [(int) $request->validated('employee_id') ?: null, (int) $request->validated('department_id') ?: null];
        $report = match ($key) {
            'salary-sheet' => $reports->salarySheet(substr($from, 0, 7), substr($to, 0, 7), $department, $employee),
            'department-cost' => $reports->departmentCost(substr($from, 0, 7), substr($to, 0, 7)),
            'loan-ledger' => $reports->loanLedger($from, $to, $employee),
        };

        return $this->render($request, $report, $key, ['title' => self::REPORTS[$key][0], 'filters' => self::REPORTS[$key][1], 'options' => collect(),
            'employees' => Employee::query()->withTrashed()->orderBy('employee_name')->pluck('employee_name', 'id'), 'departments' => Department::query()->orderBy('name')->pluck('name', 'id')]);
    }
}
