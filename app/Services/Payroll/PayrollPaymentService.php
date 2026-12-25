<?php

namespace App\Services\Payroll;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\PayrollPayment;
use App\Models\PayrollRun;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;
use App\Services\Accounting\VoucherService;
use App\Services\Accounting\VoucherSource;
use Illuminate\Support\Facades\DB;

/** Pays salaries of a posted payroll by one voucher: Dr salaries payable per employee, Cr cash or bank. In full or in part. */
class PayrollPaymentService implements VoucherSource
{
    public function __construct(private readonly VoucherService $vouchers, private readonly PayrollService $payroll, private readonly AccountingSettings $settings) {}

    /** @param array{account_id: int, pay_date: string, amounts: array<int, ?string>, cheque_no?: ?string, cheque_date?: ?string} $data amounts by payroll line id */
    public function create(PayrollRun $run, array $data, User $by): PayrollPayment
    {
        return DB::transaction(function () use ($run, $data, $by) {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            $amounts = array_filter(array_map(fn ($a) => Money::of($a), $data['amounts']), fn ($a) => Money::isPositive($a));
            if ($amounts === []) {
                throw new AccountingException('Choose at least one employee to pay.');
            }
            $this->check($run, $amounts, $data['pay_date'], 'left');
            $payment = PayrollPayment::create(['payroll_run_id' => $run->id, 'created_by' => $by->id]);
            $lines = $run->lines()->with('employee')->findMany(array_keys($amounts));
            $payment->lines()->createMany($lines->map(fn ($l) => ['payroll_line_id' => $l->id, 'amount' => $amounts[$l->id]])->all());
            $payable = $this->settings->account('salaries_payable');
            $voucher = $this->vouchers->generate('payroll', $run, Account::query()->findOrFail($data['account_id']), true, $data['pay_date'], Money::sum($amounts), '1',
                $lines->map(fn ($l) => VoucherService::line($payable, 'debit', $amounts[$l->id], 'employee', $l->employee_id))->all(), [
                    'paid_to' => $lines->count() === 1 ? $lines->first()->employee->employee_name : "{$lines->count()} employees",
                    'cheque_no' => $data['cheque_no'] ?? null, 'cheque_date' => $data['cheque_date'] ?? null, 'narration' => "Salaries {$run->monthName()} ({$run->number})",
                ]);
            $payment->update(['voucher_id' => $voucher->id]);

            return $payment;
        }, 3);
    }

    public function prepare(Voucher $voucher): void
    {
        $run = PayrollRun::query()->lockForUpdate()->findOrFail($voucher->source_id);
        $payment = PayrollPayment::query()->with('lines')->where('voucher_id', $voucher->id)->firstOrFail();
        $this->check($run, $payment->lines->pluck('amount', 'payroll_line_id')->all(), $voucher->voucher_date->toDateString(), 'net');
    }

    public function reversing(Voucher $voucher, string $date): void {}

    public function saved(Voucher $voucher): void {}

    /** @param string $limit 'left' = not yet paid or waiting to be paid, 'net' = not yet paid */
    private function check(PayrollRun $run, array $amounts, string $date, string $limit): void
    {
        if (! $run->isPosted()) {
            throw new AccountingException("{$run->number} is {$run->doc_status}. Only a posted payroll can be paid.");
        }
        if ($date < $run->run_date->toDateString()) {
            throw new AccountingException('Salaries can\'t be paid before the payroll date ('.$run->run_date->format('d M Y').').');
        }
        $unpaid = $this->payroll->unpaid($run);
        $lines = $run->lines()->with('employee')->findMany(array_keys($amounts))->keyBy('id');
        foreach ($amounts as $id => $amount) {
            $line = $lines[$id] ?? throw new AccountingException('An employee in this payment is not in this payroll.');
            $left = $limit === 'left' ? $unpaid[$id]['left'] : Money::sub($line->net, $unpaid[$id]['paid']);
            if (Money::cmp($amount, $left) > 0) {
                throw new AccountingException('Only PKR '.Money::format($left)." is left to pay to {$line->employee->employee_name}.");
            }
        }
    }
}
