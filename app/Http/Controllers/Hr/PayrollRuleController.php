<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\SavePayrollRulesRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PayrollRule;
use App\Models\Shift;
use App\Services\Accounting\AccountingSettings;
use App\Services\Hr\PayrollRules;
use Illuminate\Http\Request;

class PayrollRuleController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:hr-settings.edit');
    }

    public function edit(Request $request, PayrollRules $rules, AccountingSettings $settings)
    {
        $scope = in_array($request->query('scope'), ['department', 'employee'], true) ? $request->query('scope') : 'company';
        $target = match ($scope) {
            'department' => Department::query()->findOrFail($request->integer('scope_id')),
            'employee' => Employee::query()->findOrFail($request->integer('scope_id')),
            default => null,
        };
        // What applies when a rule is left empty at this level.
        $inherited = match ($scope) {
            'employee' => $rules->merged($target->department_id),
            'department' => $rules->merged(),
            default => $rules->merged(),
        };

        return view('hr.payroll-rules', [
            'scope' => $scope, 'target' => $target, 'own' => $scope === 'company' ? $rules->merged() : $rules->own($scope, $target->id), 'inherited' => $inherited,
            'shifts' => Shift::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'employees' => Employee::query()->orderBy('employee_name')->pluck('employee_name', 'id'),
            'overrides' => PayrollRule::query()->where('scope', '<>', 'company')->get()->groupBy('scope')->map(fn ($g) => $g->pluck('scope_id')->unique()),
            'leaveYearStart' => $settings->get('leave_year_start_month'),
        ]);
    }

    public function update(SavePayrollRulesRequest $request, PayrollRules $rules, AccountingSettings $settings)
    {
        [$scope, $id] = [$request->validated('scope'), (int) $request->validated('scope_id')];
        $values = $request->validated('rules');
        if (array_key_exists('weekly_off', $values)) {
            $values['weekly_off'] = $values['weekly_off'] === null ? null : implode(',', $values['weekly_off']);
        }
        $rules->save($scope, $scope === 'company' ? 0 : $id, $values);
        if ($scope === 'company') {
            $settings->set('leave_year_start_month', (string) $request->validated('leave_year_start_month'));
        }

        return redirect()->route('payroll-rules.edit', $scope === 'company' ? [] : ['scope' => $scope, 'scope_id' => $id])->with('success', 'Payroll rules saved. Draft payrolls use them when they are recalculated.');
    }
}
