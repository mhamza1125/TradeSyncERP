<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\StoreEmployeeSalaryRequest;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Services\Payroll\PayrollLock;
use Illuminate\Support\Facades\DB;

/** Dated salaries. A salary is never edited: add a new one from its start date. */
class EmployeeSalaryController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:salary-figures.edit');
    }

    public function store(StoreEmployeeSalaryRequest $request, Employee $employee, PayrollLock $lock)
    {
        DB::transaction(function () use ($request, $employee, $lock) {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->first();
            $lock->check([$employee->id], substr($request->validated('effective_from'), 0, 7));
            $salary = $employee->salaries()->create($request->safe()->only(['effective_from', 'basic', 'note']) + ['created_by' => $request->user()->id]);
            foreach ($request->validated('allowances') ?? [] as $row) {
                if ($row['allowance_type_id'] ?? null) {
                    $salary->allowances()->create($row);
                }
            }
        });

        return redirect()->route('masters.employees.show', $employee)->withFragment('salary')->with('success', 'Salary saved.');
    }

    public function destroy(Employee $employee, EmployeeSalary $salary, PayrollLock $lock)
    {
        abort_unless($salary->employee_id === $employee->id, 404);
        DB::transaction(function () use ($employee, $salary, $lock) {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->first();
            $lock->check([$employee->id], $salary->effective_from->format('Y-m'));
            $salary->delete();
        });

        return redirect()->route('masters.employees.show', $employee)->withFragment('salary')->with('success', 'Salary removed.');
    }
}
