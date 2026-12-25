<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\PayrollRule;
use App\Models\Shift;

/** Payroll rules: set for the company, overridden by department, then by employee. The most specific one wins. */
class PayrollRules
{
    public const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    /** rule => [label, default, choices or validation rules, help] */
    public const RULES = [
        'shift_id' => ['Shift', '', 'shift', 'Lateness is counted from the start of the shift.'],
        'weekly_off' => ['Weekly off days', '0', 'days', null],
        'hours_per_day' => ['Hours in a working day', '8', ['numeric', 'decimal:0,2', 'min:1', 'max:24'], null],
        'daily_rate_basis' => ['Daily rate: monthly salary divided by', 'fixed', ['fixed' => 'A fixed number of days', 'calendar' => 'Calendar days of the month', 'working' => 'Working days of the month'], null],
        'daily_rate_days' => ['Fixed number of days', '30', ['numeric', 'decimal:0,2', 'min:1', 'max:31'], 'Used when the daily rate is a fixed number of days.'],
        'late_method' => ['Late deduction', 'hourly', ['hourly' => 'By the hour', 'count' => 'A day for a number of lates', 'none' => 'No deduction'], null],
        'lates_per_day' => ['Lates that cost one day', '3', ['integer', 'min:1', 'max:31'], 'Used when lates are counted.'],
        'grace_minutes' => ['Grace time (minutes)', '15', ['integer', 'min:0', 'max:240'], 'Arriving within it is not late. After it, the full lateness counts.'],
        'absence_deduction' => ['Unpaid absence', 'yes', ['yes' => 'Deducted automatically', 'no' => 'Not deducted'], null],
        'overtime' => ['Overtime', 'no', ['no' => 'Not paid', 'yes' => 'Paid'], null],
        'overtime_rate' => ['Overtime rate (times the hourly rate)', '1.5', ['numeric', 'decimal:0,2', 'min:0', 'max:10'], 'Used when overtime is paid.'],
        'negative_net' => ['When deductions are more than the pay', 'carry', ['carry' => 'Pay 0 and carry the rest forward', 'stop' => 'Do not allow approval'], null],
    ];

    /** @var array<string, array<string, string>>|null "scope:id" => rule => value */
    private ?array $stored = null;

    /** @return array<string, string> the rules that apply to an employee */
    public function for(Employee $employee): array
    {
        return $this->merged($employee->department_id, $employee->id);
    }

    /** @return array<string, string> the rules for the company, or for a department or employee including what it inherits */
    public function merged(?int $departmentId = null, ?int $employeeId = null): array
    {
        return array_merge($this->defaults(), $this->own('company'), $departmentId ? $this->own('department', $departmentId) : [], $employeeId ? $this->own('employee', $employeeId) : []);
    }

    /** @return array<string, string> only what is set at this level */
    public function own(string $scope, int $id = 0): array
    {
        $this->stored ??= PayrollRule::query()->get()->groupBy(fn ($r) => "{$r->scope}:{$r->scope_id}")->map(fn ($g) => $g->pluck('value', 'rule')->all())->all();

        return $this->stored["{$scope}:{$id}"] ?? [];
    }

    /** @param array<string, ?string> $values null or '' removes the setting at this level */
    public function save(string $scope, int $id, array $values): void
    {
        foreach (array_intersect_key($values, self::RULES) as $rule => $value) {
            $row = PayrollRule::query()->where(['scope' => $scope, 'scope_id' => $id, 'rule' => $rule])->first();
            if ($value === null || $value === '') {
                $row?->delete();
            } else {
                ($row ?? new PayrollRule(['scope' => $scope, 'scope_id' => $id, 'rule' => $rule]))->fill(['value' => (string) $value])->save();
            }
        }
        $this->stored = null;
    }

    /** A rule's value in words. */
    public static function text(string $rule, string $value): string
    {
        $spec = self::RULES[$rule][2];
        if ($spec === 'shift') {
            return $value === '' ? 'None' : (Shift::query()->find($value)?->name ?? 'None');
        }
        if ($spec === 'days') {
            return $value === 'none' ? 'None' : implode(', ', array_map(fn ($d) => self::DAYS[(int) $d], explode(',', $value)));
        }

        return is_string(array_key_first($spec)) ? $spec[$value] : $value;
    }

    private function defaults(): array
    {
        return array_map(fn ($r) => $r[1], self::RULES);
    }
}
