<?php

namespace Tests\Support;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Hr\LeaveService;
use App\Services\Hr\PayrollRules;
use Database\Seeders\HrSetupSeeder;
use Illuminate\Support\Facades\Route;

/** Employees, leave and rules. Use with BuildsAccounting ("today" is Friday 20 Nov 2026). */
trait BuildsHr
{
    protected function setUpHr(): void
    {
        $this->seed(HrSetupSeeder::class);
    }

    protected function employee(string $name, ?string $basic = '30000', array $extra = []): Employee
    {
        $employee = Employee::create($extra + ['employee_name' => $name, 'department' => 'QC', 'designation' => 'Inspector', 'phone' => '000', 'joining_date' => '2026-01-01', 'status' => true]);
        if ($basic !== null) {
            $employee->salaries()->create(['effective_from' => $employee->joining_date, 'basic' => $basic]);
        }

        return $employee->refresh();
    }

    protected function rule(string $rule, string $value, string $scope = 'company', int $id = 0): void
    {
        app(PayrollRules::class)->save($scope, $id, [$rule => $value]);
        // A test keeps its controllers between requests, and with them the rules they have read.
        foreach (Route::getRoutes() as $route) {
            $route->flushController();
        }
    }

    /** An approved leave request. */
    protected function leave(Employee $employee, string $type, string $from, ?string $to = null, bool $half = false, ?User $by = null): LeaveRequest
    {
        $service = app(LeaveService::class);
        $request = $service->request(['employee_id' => $employee->id, 'leave_type_id' => LeaveType::query()->where('name', $type)->value('id'), 'from_date' => $from, 'to_date' => $to ?? $from, 'half_day' => $half], $by ?? $this->admin);
        $service->decide($request, true, $this->approver);

        return $request->refresh();
    }
}
