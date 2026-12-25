<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\StoreEmployeeSalaryRequest;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use Illuminate\Support\Facades\DB;

/** Dated salaries. A salary is never edited: add a new one from its start date. */
class EmployeeSalaryController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:salary-figures.edit');
    }

    public function store(StoreEmployeeSalaryRequest $request, Employee $employee)
    {
        DB::transaction(function () use ($request, $employee) {
            $salary = $employee->salaries()->create($request->safe()->only(['effective_from', 'basic', 'note']) + ['created_by' => $request->user()->id]);
            foreach ($request->validated('allowances') ?? [] as $row) {
                if ($row['allowance_type_id'] ?? null) {
                    $salary->allowances()->create($row);
                }
            }
        });

        return redirect()->route('masters.employees.show', $employee)->withFragment('salary')->with('success', 'Salary saved.');
    }

    public function destroy(Employee $employee, EmployeeSalary $salary)
    {
        abort_unless($salary->employee_id === $employee->id, 404);
        $salary->delete();

        return redirect()->route('masters.employees.show', $employee)->withFragment('salary')->with('success', 'Salary removed.');
    }
}
