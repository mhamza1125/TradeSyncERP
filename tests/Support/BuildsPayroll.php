<?php

namespace Tests\Support;

use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\PayrollRun;
use App\Models\Voucher;
use App\Services\Accounting\ControlAccounts;
use App\Services\Payroll\PayrollService;

/** Payroll through the real screens. Use with BuildsAccounting and BuildsHr, and set $this->cash. */
trait BuildsPayroll
{
    /** @param list<Employee>|null $employees null = everyone who can be paid */
    protected function payroll(string $month, ?array $employees = null, ?string $date = null): PayrollRun
    {
        $this->actingAs($this->admin);
        $ids = $employees ? collect($employees)->pluck('id')->all()
            : collect(app(PayrollService::class)->candidates($month))->where('problem', null)->pluck('employee.id')->all();
        $this->post(route('payroll.store'), ['month' => $month, 'run_date' => $date ?? min(date('Y-m-t', strtotime("{$month}-01")), '2026-11-20'), 'employee_ids' => $ids])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        return PayrollRun::query()->latest('id')->first()->load('lines.components', 'lines.employee');
    }

    protected function loan(Employee $employee, string $amount, string $installment, string $first, string $kind = 'loan', bool $post = true, bool $opening = false, string $date = '2026-10-01'): EmployeeLoan
    {
        $this->actingAs($this->admin)->post(route('employee-loans.store'), ['kind' => $kind, 'employee_id' => $employee->id, 'loan_date' => $date, 'amount' => $amount, 'installment' => $installment,
            'first_month' => max($first, substr($date, 0, 7)), 'is_opening' => $opening ? 1 : 0, 'account_id' => $opening ? '' : $this->cash->id])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $loan = EmployeeLoan::query()->latest('id')->first();
        if ($post) {
            $this->postDocument('vouchers', $loan->voucher);
        }
        $this->actingAs($this->admin);

        return $loan->load('installments', 'voucher');
    }

    protected function repay(EmployeeLoan $loan, string $amount, string $kind = 'repayment'): void
    {
        $this->actingAs($this->admin)->post(route('employee-loans.repay', $loan), ['kind' => $kind, 'repay_date' => '2026-11-10', 'amount' => $amount, 'account_id' => $kind === 'repayment' ? $this->cash->id : '', 'reason' => 'Agreed with owner'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->postDocument('vouchers', $loan->repayments()->reorder('id', 'desc')->first()->voucher);
        $this->actingAs($this->admin);
    }

    protected function adjust(PayrollRun $run, string $name, array $values = [], array $others = []): void
    {
        $line = $run->lines()->with('employee')->get()->firstWhere('employee.employee_name', $name);
        $this->actingAs($this->admin)->put(route('payroll.lines.update', $line), compact('values', 'others'))->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    /** @param array<int, string>|null $amounts by line id; null = everything */
    protected function paySalaries(PayrollRun $run, Account $from, ?array $amounts = null, string $date = '2026-11-05'): Voucher
    {
        $this->actingAs($this->admin)->post(route('payroll.pay', $run), ['account_id' => $from->id, 'pay_date' => $date, 'amounts' => $amounts ?? $run->lines()->pluck('net', 'id')->all()])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $voucher = $run->payments()->reorder('id', 'desc')->first()->voucher;
        $this->postDocument('vouchers', $voucher);
        $this->actingAs($this->admin);

        return $voucher->refresh();
    }

    protected function summary(Employee $employee, string $month, string $absent, string $late = '0', string $count = '0'): void
    {
        $this->actingAs($this->admin)->post(route('attendance.month.save'), ['month' => $month, 'rows' => [$employee->id => ['absent_days' => $absent, 'late_minutes' => $late, 'late_count' => $count, 'present_days' => '0']]])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    /** Loans, advances and unpaid salaries agree with their control accounts today and at the end of each month. */
    protected function assertPayrollAgrees(): void
    {
        foreach (['2026-10-31', '2026-11-20'] as $date) {
            foreach (app(ControlAccounts::class)->compare($date) as $row) {
                $this->assertSame('0.00', $row['gap'], "{$row['name']} on {$date}");
            }
        }
        $this->assertBooksBalance();
    }
}
