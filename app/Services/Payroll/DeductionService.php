<?php

namespace App\Services\Payroll;

use App\Exceptions\AccountingException;
use App\Models\DeductionType;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Accounting\Money;
use Illuminate\Support\Facades\DB;

/** Deductions for broken company rules: recorded when they happen, taken by the next payroll. */
class DeductionService
{
    /** @param array<string, mixed> $data validated by StoreEmployeeDeductionRequest */
    public function create(array $data, User $by): EmployeeDeduction
    {
        return DB::transaction(function () use ($data, $by) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
            if (! $employee->employedOn($data['incident_date'])) {
                throw new AccountingException("{$employee->employee_name} is not employed on this date.");
            }
            $type = DeductionType::query()->where('is_active', true)->findOrFail($data['deduction_type_id']);

            return EmployeeDeduction::create(['basis' => $type->basis, 'value' => blank($data['value'] ?? null) ? $type->default_value : $data['value'], 'created_by' => $by->id] + $data);
        });
    }

    public function cancel(EmployeeDeduction $deduction, string $reason, User $by): void
    {
        DB::transaction(function () use ($deduction, $reason, $by) {
            Employee::query()->withTrashed()->lockForUpdate()->findOrFail($deduction->employee_id);
            $deduction = EmployeeDeduction::query()->lockForUpdate()->findOrFail($deduction->id);
            if ($deduction->status !== 'Active') {
                throw new AccountingException('This deduction is already cancelled.');
            }
            // A draft payroll is recalculated without it; an approved or posted one keeps what was agreed.
            $run = PayrollRun::query()->whereIn('doc_status', ['Approved', 'Posted'])->whereHas('lines.components', fn ($q) => $q->where('employee_deduction_id', $deduction->id))->first();
            if ($run) {
                throw new AccountingException("{$run->number} is {$run->doc_status} and has taken this deduction. ".($run->doc_status === 'Approved' ? 'Return that payroll to draft first.' : 'Reverse that payroll first.'));
            }
            $deduction->update(['status' => 'Cancelled', 'cancel_reason' => $reason, 'cancelled_by' => $by->id]);
        });
    }

    /**
     * What the payroll of a month should take: everything up to the end of the month that no other payroll has taken.
     *
     * @return list<array{deduction: EmployeeDeduction, label: string, amount: string}>
     */
    public function due(PayrollRun $run, int $employeeId, string $to, string $dailyRate): array
    {
        $taken = EmployeeDeduction::query()->where('employee_id', $employeeId)->taken($run->id)->pluck('id');

        return EmployeeDeduction::query()->with('type')->where(['employee_id' => $employeeId, 'status' => 'Active'])->where('incident_date', '<=', $to)->whereNotIn('id', $taken)
            ->orderBy('incident_date')->orderBy('id')->get()->map(fn (EmployeeDeduction $d) => ['deduction' => $d, 'label' => "{$d->type->name} ({$d->incident_date->format('d M')})",
                'amount' => $d->basis === 'days' ? Money::mul($dailyRate, $d->value) : $d->value])->all();
    }
}
