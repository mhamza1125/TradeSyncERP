<?php

namespace Tests\Feature\Payroll;

use App\Models\Account;
use App\Models\AllowanceType;
use App\Models\Employee;
use App\Models\FiscalPeriod;
use App\Models\SalaryRun;
use App\Services\Accounting\Money;
use App\Services\Payroll\LoanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsHr;
use Tests\Support\BuildsPayroll;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use BuildsAccounting, BuildsHr, BuildsPayroll, RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->setUpHr();
        $this->cash = $this->moneyAccount('Main Cash', 'Cash', '1000000');
    }

    public function test_the_worked_example_posts_as_documented(): void
    {
        $e = $this->employee('Ali', null);
        $salary = $e->salaries()->create(['effective_from' => '2026-01-01', 'basic' => '100000']);
        $salary->allowances()->create(['allowance_type_id' => AllowanceType::create(['name' => 'House', 'is_active' => true])->id, 'kind' => 'percent', 'value' => '10']);
        $this->loan($e, '60000', '5000', '2026-10');
        $this->loan($e, '10000', '10000', '2026-10', 'advance');
        $this->summary($e, '2026-10', absent: '1');
        $run = $this->payroll('2026-10');
        $this->adjust($run, 'Ali', others: [['label' => 'Fine', 'amount' => '500']]);
        $entry = $this->postDocument('payroll', $run->refresh());

        $this->assertSame(['5110 D 96666.67', '5120 D 10000.00', '4910 C 500.00', '1420 C 10000.00', '1410 C 5000.00', '2130 C 91166.67'], $this->linesOf($entry));
        $this->assertSame(['110000.00', '18833.33', '91166.67'], [$run->refresh()->earnings, $run->deductions, $run->net]);

        $payment = $this->paySalaries($run, $this->cash);
        $this->assertSame(['2130 D 91166.67', 'Main Cash C 91166.67'], $this->linesOf($payment->journalEntry));
        $this->assertSame('0.00', $this->balanceOf('salaries_payable'));
        $this->assertPayrollAgrees();
    }

    public function test_fault_13_a_loan_balance_carries_on_and_recovery_never_exceeds_it(): void
    {
        $e = $this->employee('Ali');
        $loan = $this->loan($e, '1000', '1000', '2026-10');
        $run = $this->payroll('2026-10');
        $part = $run->lines->first()->components->firstWhere('kind', 'loan');
        $this->put(route('payroll.lines.update', $run->lines->first()), ['values' => [$part->id => ['entered' => '9000', 'reason' => 'Take more']]])->assertSessionHas('error');
        $this->put(route('payroll.lines.update', $run->lines->first()), ['values' => [$part->id => ['entered' => '400', 'reason' => 'Less this month']]])->assertSessionHasNoErrors();
        $this->postDocument('payroll', $run->refresh());
        $this->assertSame('600.00', app(LoanService::class)->balance($loan));

        $next = $this->payroll('2026-11');
        $this->assertSame('600.00', $next->lines->first()->total('loan'), 'what was not taken in October is due in November');
        // The balance is used up by something else before this payroll is posted.
        $this->repay($loan, '500');
        $this->actingAs($this->approver)->post(route('documents.action', ['payroll', $next->id, 'approve']))->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('payroll.recalculate', $next));
        $this->postDocument('payroll', $next->refresh());
        $this->assertSame('0.00', app(LoanService::class)->balance($loan));
        $this->assertPayrollAgrees();
    }

    public function test_fault_14_an_advance_is_paid_by_voucher_and_recovered_from_the_next_salary(): void
    {
        $e = $this->employee('Ali');
        $advance = $this->loan($e, '8000', '8000', '2026-10', 'advance', post: false);
        $this->assertSame('CPV', $advance->voucher->type);
        $run = $this->payroll('2026-10');
        $this->assertSame('0.00', $run->lines->first()->total('advance'), 'not paid out yet, so nothing to recover');
        $this->postDocument('vouchers', $advance->voucher);
        $this->assertSame('992000.00', $this->balanceOf($this->cash->ledgerAccount));
        $this->post(route('payroll.recalculate', $run));
        $this->assertSame('8000.00', $run->lines()->first()->load('components')->total('advance'));
        $this->postDocument('payroll', $run->refresh());
        $this->assertSame('0.00', $this->balanceOf('salary_advances'));
        // The voucher can't be undone while the payroll that recovered it stands.
        $this->actingAs($this->admin)->reverseDocument('vouchers', $advance->voucher->refresh(), '2026-11-20')->assertSessionHas('error');
        $this->reverseDocument('payroll', $run->refresh(), '2026-11-20')->assertSessionHas('success');
        $this->reverseDocument('vouchers', $advance->voucher->refresh(), '2026-11-20')->assertSessionHas('success');
        $this->assertPayrollAgrees();
    }

    public function test_fault_15_pay_is_never_negative_and_the_rest_is_carried_forward(): void
    {
        $e = $this->employee('Ali', '30000');
        $loan = $this->loan($e, '5000', '5000', '2026-10');
        $run = $this->payroll('2026-10');
        $this->adjust($run, 'Ali', others: [['label' => 'Damage', 'amount' => '50000', 'reason' => 'Laptop']]);
        $line = $run->lines()->with('components')->first();
        $this->assertSame(['0.00', '20000.00', '0.00'], [$line->net, $line->carried_forward, $line->total('loan')]);
        $entry = $this->postDocument('payroll', $run->refresh());
        $this->assertSame(['5110 D 30000.00', '4910 C 30000.00'], $this->linesOf($entry));
        $this->assertSame('5000.00', app(LoanService::class)->balance($loan));

        $next = $this->payroll('2026-11');
        $line = $next->lines->first();
        $this->assertSame(['20000.00', '5000.00', '5000.00'], [$line->total('brought_forward'), $line->total('loan'), $line->net]);
        $this->postDocument('payroll', $next);
        $this->actingAs($this->admin)->reverseDocument('payroll', $run->refresh(), '2026-11-20')->assertSessionHas('error');
        $this->assertPayrollAgrees();

        // The other choice: refuse instead of carrying forward.
        $b = $this->employee('Bilal', '30000');
        $this->rule('negative_net', 'stop');
        $run = $this->payroll('2026-10', [$b]);
        $this->adjust($run, 'Bilal', others: [['label' => 'Damage', 'amount' => '50000']]);
        $this->actingAs($this->approver)->post(route('documents.action', ['payroll', $run->id, 'approve']))->assertSessionHas('error');
    }

    public function test_fault_16_unpaid_days_are_deducted_without_typing_an_amount(): void
    {
        $e = $this->employee('Ali', '30000');
        $this->leave($e, 'Unpaid leave', '2026-10-12', '2026-10-14');
        $this->summary($e, '2026-10', absent: '7');
        $line = $this->payroll('2026-10')->lines->first();
        $this->assertSame(['10000.00', '20000.00'], [$line->total('absence'), $line->net]);

        $away = $this->employee('Never here', '30000');
        $this->summary($away, '2026-10', absent: '27');
        $this->assertSame('0.00', $this->payroll('2026-10', [$away])->lines->first()->net, 'absent on all 27 working days');
    }

    public function test_fault_17_joiners_and_leavers_are_paid_for_the_days_they_were_employed(): void
    {
        $this->employee('Joined 25 Oct', '31000', ['joining_date' => '2026-10-25']);
        $this->employee('Joins in December', '31000', ['joining_date' => '2026-12-01']);
        $this->employee('Left in September', '31000', ['leaving_date' => '2026-09-30']);
        $leaver = $this->employee('Left 10 Oct', '31000', ['leaving_date' => '2026-10-10', 'status' => false]);
        $this->employee('Inactive', '31000', ['status' => false]);
        $this->employee('No salary', null);
        $this->loan($leaver, '6000', '1000', '2026-09', date: '2026-09-01');
        $run = $this->payroll('2026-10');
        $this->assertEquals(['Joined 25 Oct' => '7000.00', 'Left 10 Oct' => '4000.00'], $run->lines->mapWithKeys(fn ($l) => [$l->employee->employee_name => $l->net])->all(), 'the last salary takes the whole loan of 6,000');
        $this->get(route('payroll.show', $run))->assertOk()->assertSee('inactive, but has no leaving date')->assertSee('no salary entered');
        foreach (['Joins in December', 'No salary'] as $name) {
            $this->post(route('payroll.employees.add', $run), ['employee_ids' => [Employee::query()->where('employee_name', $name)->value('id')]])->assertSessionHas('error');
        }
    }

    public function test_fault_18_late_time_follows_the_rules_and_300_hours_is_no_server_error(): void
    {
        $e = $this->employee('Ali', '24000');
        $this->summary($e, '2026-10', absent: '0', late: '90', count: '7');
        $run = $this->payroll('2026-10');
        // 24,000 / 30 = 800 a day, 100 an hour.
        $this->assertSame('150.00', $run->lines->first()->total('late'));
        foreach ([['daily_rate_basis', 'working', '166.67'], ['late_method', 'count', '1777.78'], ['late_method', 'none', '0.00']] as [$rule, $value, $late]) {
            $this->rule($rule, $value);
            $this->post(route('payroll.recalculate', $run))->assertSessionHas('success');
            $this->assertSame($late, $run->lines()->first()->load('components')->total('late'), "{$rule} = {$value}");
        }
        $this->rule('late_method', 'hourly');
        $this->summary($e, '2026-10', absent: '0', late: '18000');
        $this->post(route('payroll.recalculate', $run))->assertSessionHas('success');
        $this->assertSame('0.00', $run->lines()->first()->net);
    }

    public function test_overtime_is_paid_only_when_the_rule_says_so(): void
    {
        $e = $this->employee('Ali', '24000');
        $this->post(route('attendance.month.save'), ['month' => '2026-10', 'rows' => [$e->id => ['present_days' => '27', 'overtime_minutes' => '120']]])->assertSessionHas('success');
        $run = $this->payroll('2026-10');
        $this->assertSame('0.00', $run->lines->first()->total('overtime'));
        $this->rule('overtime', 'yes', 'employee', $e->id);
        $this->post(route('payroll.recalculate', $run));
        $this->assertSame('300.00', $run->lines()->first()->load('components')->total('overtime'));
        $this->assertContains('5130 D 300.00', $this->linesOf($this->postDocument('payroll', $run->refresh())));
    }

    public function test_fault_19_a_missed_employee_is_paid_in_a_second_run_but_nobody_twice(): void
    {
        [$a, $b] = [$this->employee('Ali'), $this->employee('Bilal')];
        $first = $this->payroll('2026-10', [$a]);
        $this->postDocument('payroll', $first);
        $this->actingAs($this->admin)->get(route('payroll.create', ['month' => '2026-10']))->assertOk()->assertSee('already in '.$first->number);
        $this->post(route('payroll.store'), ['month' => '2026-10', 'run_date' => '2026-10-31', 'employee_ids' => [$a->id, $b->id]])->assertSessionHas('error');
        $second = $this->payroll('2026-10', [$b]);
        $this->assertSame(['Bilal'], $second->lines->pluck('employee.employee_name')->all());
        // Cancelling frees the employee for another run; so does a reversal.
        $this->post(route('documents.action', ['payroll', $second->id, 'cancel']), ['reason' => 'Wrong date'])->assertSessionHas('success');
        $this->reverseDocument('payroll', $first->refresh(), '2026-11-20')->assertSessionHas('success');
        $this->assertCount(2, $this->payroll('2026-10', [$a, $b])->lines);
        $this->assertSame('0.00', $this->balanceOf('salaries_payable'));
    }

    public function test_an_employee_paid_in_an_old_salary_sheet_is_not_paid_again(): void
    {
        $e = $this->employee('Ali');
        $old = SalaryRun::create(['month' => '2026-10', 'account_id' => $this->cash->id, 'status' => 'Paid', 'total_net_payable' => '30000', 'processed_by' => $this->admin->id]);
        $old->lines()->create(['employee_id' => $e->id, 'basic_salary' => '30000']);
        $this->post(route('payroll.store'), ['month' => '2026-10', 'run_date' => '2026-10-31', 'employee_ids' => [$e->id]])->assertSessionHas('error');
        $this->get(route('payroll.create', ['month' => '2026-10']))->assertSee('already paid in the old salary sheet');
        $this->assertCount(1, $this->payroll('2026-11', [$e])->lines);

        // Old sheets can only be read.
        $this->get(route('salary.show', $old))->assertOk()->assertSee('30,000.00');
        $this->get(route('salary.export-pdf', $old))->assertOk()->assertHeader('content-type', 'application/pdf');
        foreach (['put', 'patch', 'delete'] as $method) {
            $this->$method("/salary/{$old->id}")->assertMethodNotAllowed();
        }
        $this->expectException(\RuntimeException::class);
        $old->delete();
    }

    public function test_fault_20_dates_in_the_future_are_refused(): void
    {
        $e = $this->employee('Ali');
        foreach ([['2031-01', '2031-01-31'], ['2026-11', '2031-01-31'], ['2026-10', '2026-09-30']] as [$month, $date]) {
            $this->post(route('payroll.store'), ['month' => $month, 'run_date' => $date, 'employee_ids' => [$e->id]])->assertSessionHasErrors();
        }
        $run = $this->payroll('2026-10');
        $this->postDocument('payroll', $run);
        $pay = ['account_id' => $this->cash->id, 'amounts' => [$run->lines->first()->id => '100']];
        $this->actingAs($this->admin)->post(route('payroll.pay', $run), $pay + ['pay_date' => '2031-01-01'])->assertSessionHasErrors('pay_date');
        $this->post(route('payroll.pay', $run), $pay + ['pay_date' => '2026-10-30'])->assertSessionHas('error');
        $this->assertSame(0, $run->payments()->count());
    }

    public function test_salaries_are_paid_in_part_and_never_more_than_is_owed(): void
    {
        [$a, $b] = [$this->employee('Ali', '30000'), $this->employee('Bilal', '20000')];
        $run = $this->payroll('2026-10');
        $this->post(route('payroll.pay', $run), ['account_id' => $this->cash->id, 'pay_date' => '2026-11-01', 'amounts' => [$run->lines->first()->id => '1']])->assertSessionHas('error');
        $this->postDocument('payroll', $run);
        $this->actingAs($this->admin);
        $line = $run->lines->firstWhere('employee_id', $a->id);
        $first = $this->paySalaries($run, $this->cash, [$line->id => '12000']);
        $this->assertSame('-38000.00', $this->balanceOf('salaries_payable'));

        // Two payments prepared for the same money: the second is refused when it is prepared.
        $pay = fn (string $amount) => $this->actingAs($this->admin)->post(route('payroll.pay', $run), ['account_id' => $this->cash->id, 'pay_date' => '2026-11-10', 'amounts' => [$line->id => $amount]]);
        $pay('18000')->assertSessionHas('success');
        $pay('1')->assertSessionHas('error');
        $this->reverseDocument('payroll', $run->refresh(), '2026-11-20')->assertSessionHas('error');
        $waiting = $run->payments()->reorder('id', 'desc')->first()->voucher;
        $this->reverseDocument('vouchers', $first, '2026-11-15')->assertSessionHas('success');
        $this->postDocument('vouchers', $waiting);
        $this->get(route('payroll.show', $run))->assertOk()->assertSee('12,000.00');
        $this->paySalaries($run, $this->cash, [$line->id => '12000', $run->lines->firstWhere('employee_id', $b->id)->id => '20000']);
        $this->assertSame('0.00', $this->balanceOf('salaries_payable'));
        $this->assertPayrollAgrees();
    }

    public function test_salaries_cannot_overdraw_cash_and_a_double_click_posts_once(): void
    {
        $this->employee('Ali', '30000');
        $run = $this->payroll('2026-10');
        $poor = $this->moneyAccount('Petty cash', 'Cash', '1000');
        $this->postDocument('payroll', $run);
        $post = route('documents.action', ['payroll', $run->id, 'post']);
        $this->actingAs($this->approver)->post($post)->assertSessionHas('error');
        $this->assertSame('30000.00', $this->balanceOf('salaries_expense'));

        $this->actingAs($this->admin)->post(route('payroll.pay', $run), ['account_id' => $poor->id, 'pay_date' => '2026-11-01', 'amounts' => [$run->lines->first()->id => '30000']]);
        $voucher = $run->payments()->first()->voucher;
        $this->actingAs($this->approver)->post(route('documents.action', ['vouchers', $voucher->id, 'approve-post']))->assertSessionHas('error');
        $this->assertSame('1000.00', $this->balanceOf($poor->ledgerAccount));
    }

    public function test_an_approver_approves_what_they_saw_and_then_nothing_can_change(): void
    {
        $e = $this->employee('Ali', '30000');
        $this->summary($e, '2026-10', absent: '0');
        $run = $this->payroll('2026-10');
        $approve = fn () => $this->actingAs($this->approver)->post(route('documents.action', ['payroll', $run->id, 'approve']));
        $this->post(route('documents.action', ['payroll', $run->id, 'approve']))->assertSessionHas('error');
        $this->summary($e, '2026-10', absent: '3');
        $approve()->assertSessionHas('error');
        $this->assertSame('Draft', $run->refresh()->doc_status);
        $this->actingAs($this->admin)->post(route('payroll.recalculate', $run));
        $approve()->assertSessionHas('success');

        $this->actingAs($this->admin);
        $this->post(route('attendance.month.save'), ['month' => '2026-10', 'rows' => [$e->id => ['present_days' => '27']]])->assertSessionHas('error');
        $this->post(route('attendance.day.save'), ['date' => '2026-10-05', 'rows' => [$e->id => ['status' => 'Absent']]])->assertSessionHas('error');
        $this->post(route('employee-salaries.store', $e), ['effective_from' => '2026-10-01', 'basic' => '90000'])->assertSessionHas('error');
        $this->post(route('employee-salaries.store', $e), ['effective_from' => '2026-11-01', 'basic' => '90000'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('payroll.recalculate', $run))->assertSessionHas('error');
        $this->put(route('payroll.lines.update', $run->lines->first()), ['others' => [['label' => 'x', 'amount' => '1']]])->assertSessionHas('error');
        $this->delete(route('payroll.lines.destroy', $run->lines->first()))->assertSessionHas('error');
        $this->assertSame('27000.00', $run->refresh()->net);
    }

    public function test_overrides_need_a_reason_and_survive_a_recalculation(): void
    {
        $e = $this->employee('Ali', '30000');
        $run = $this->payroll('2026-10');
        $line = $run->lines->first();
        $basic = $line->components->firstWhere('kind', 'basic');
        $this->put(route('payroll.lines.update', $line), ['values' => [$basic->id => ['entered' => '32000']]])->assertSessionHasErrors("values.{$basic->id}.reason");
        $this->put(route('payroll.lines.update', $line), ['values' => [$basic->id => ['entered' => '-1', 'reason' => 'no no']]])->assertSessionHasErrors();
        $this->put(route('payroll.lines.update', $line), ['values' => [$basic->id => ['entered' => '32000', 'reason' => 'September arrears']]])->assertSessionHasNoErrors();
        $this->summary($e, '2026-10', absent: '1');
        $this->post(route('payroll.recalculate', $run));
        $basic = $line->components()->where('kind', 'basic')->first();
        $this->assertSame(['30000.00', '32000.00', '32000.00', '31000.00'], [$basic->calculated, $basic->entered, $basic->amount, $line->refresh()->net]);
        $this->get(route('payroll.lines.show', $line))->assertOk()->assertSee('September arrears')->assertSee('30,000.00');
        $this->put(route('payroll.lines.update', $line), ['values' => [$basic->id => ['entered' => '']]])->assertSessionHasNoErrors();
        $this->assertSame('29000.00', $line->refresh()->net);
    }

    public function test_a_locked_period_blocks_payroll(): void
    {
        $this->employee('Ali');
        $run = $this->payroll('2026-10');
        $this->actingAs($this->approver)->post(route('documents.action', ['payroll', $run->id, 'approve']));
        FiscalPeriod::query()->where('start_date', '2026-10-01')->update(['status' => 'Locked']);
        $this->post(route('documents.action', ['payroll', $run->id, 'post']))->assertSessionHas('error');
        $this->assertSame('Approved', $run->refresh()->doc_status);
    }

    public function test_every_page_and_action_needs_its_permission_and_the_salary_permission(): void
    {
        $e = $this->employee('Ali');
        $loan = $this->loan($e, '1000', '1000', '2026-10');
        $run = $this->payroll('2026-10');
        $line = $run->lines->first();
        $urls = [
            ['get', route('payroll.index')], ['get', route('payroll.show', $run)], ['get', route('payroll.lines.show', $line)], ['get', route('payroll.payslips', $run)], ['get', route('payroll.create')],
            ['post', route('payroll.store')], ['post', route('payroll.recalculate', $run)], ['post', route('payroll.employees.add', $run)], ['put', route('payroll.lines.update', $line)], ['delete', route('payroll.lines.destroy', $line)], ['post', route('payroll.pay', $run)],
            ['post', route('documents.action', ['payroll', $run->id, 'approve'])], ['get', route('employee-loans.index')], ['get', route('employee-loans.create')], ['get', route('employee-loans.show', $loan)],
            ['post', route('employee-loans.store')], ['post', route('employee-loans.repay', $loan)], ['post', route('employee-loans.skip', $loan->installments->first())],
            ['get', route('reports.salary-sheet')], ['get', route('reports.department-cost')], ['get', route('reports.loan-ledger')], ['get', route('salary.index')],
        ];
        $withoutFigures = $this->userWith('payroll.index', 'payroll.create', 'payroll.edit', 'payroll.pay', 'payroll.approve', 'employee-loans.index', 'employee-loans.create', 'salary.index');
        foreach ([$this->userWith('salary-figures.view'), $withoutFigures] as $user) {
            foreach ($urls as [$method, $url]) {
                $this->actingAs($user)->$method($url)->assertForbidden();
            }
        }
        $this->actingAs($this->userWith('vouchers.index', 'vouchers.approve', 'vouchers.post'))->get(route('vouchers.show', $loan->voucher))->assertForbidden();
    }

    public function test_loans_skip_a_month_are_repaid_early_and_written_off(): void
    {
        $e = $this->employee('Ali');
        $loan = $this->loan($e, '10000', '3000', '2026-10');
        $this->assertSame(['2026-10' => '3000.00', '2026-11' => '3000.00', '2026-12' => '3000.00', '2027-01' => '1000.00'], $loan->installments->pluck('amount', 'month')->all());
        $skip = route('employee-loans.skip', $loan->installments->first());
        $this->post($skip, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post($skip, ['reason' => 'Wedding'])->assertSessionHas('success');
        $this->post($skip, ['reason' => 'Wedding'])->assertSessionHas('error');
        $this->assertSame('3000.00', $loan->installments()->where('month', '2027-02')->value('amount'));
        $run = $this->payroll('2026-10');
        $this->assertSame('0.00', $run->lines->first()->total('loan'));
        $this->postDocument('payroll', $run);

        $this->actingAs($this->admin);
        $this->post(route('employee-loans.repay', $loan), ['kind' => 'repayment', 'repay_date' => '2026-11-05', 'amount' => '10001', 'account_id' => $this->cash->id])->assertSessionHas('error');
        $this->repay($loan, '4000');
        $this->assertSame('6000.00', app(LoanService::class)->balance($loan));
        $this->assertSame('3000.00', $this->payroll('2026-11')->lines->first()->total('loan'));

        $this->post(route('employee-loans.repay', $loan), ['kind' => 'write_off', 'repay_date' => '2026-11-10', 'amount' => '6000'])->assertSessionHasErrors('reason');
        $this->repay($loan, '6000', 'write_off');
        $this->assertSame('6000.00', $this->balanceOf('loan_write_off'));
        $this->assertSame('0.00', app(LoanService::class)->balance($loan));
        $this->assertPayrollAgrees();
        $this->get(route('employee-loans.show', $loan))->assertOk()->assertSee('Written off')->assertSee('Wedding');
        // Fault 22: the employee page lists the real loans.
        $this->get(route('masters.employees.show', $e))->assertOk()->assertSee($loan->number);
        $this->get(route('employee-loans.index', ['open' => 1]))->assertOk()->assertDontSee($loan->number);
    }

    public function test_an_opening_loan_moves_no_cash(): void
    {
        $loan = $this->loan($this->employee('Ali'), '7000', '1000', '2026-10', opening: true);
        $this->assertSame(['1410 D 7000.00', '3900 C 7000.00'], $this->linesOf($loan->voucher->journalEntry));
        $this->assertSame('1000000.00', $this->balanceOf($this->cash->ledgerAccount));
    }

    public function test_reports_and_payslips(): void
    {
        [$a, $b] = [$this->employee('Ali', '30000'), $this->employee('Bilal', '20000', ['department' => 'Reporting'])];
        $this->loan($a, '5000', '2000', '2026-10');
        $run = $this->payroll('2026-10');
        $this->postDocument('payroll', $run);
        $this->paySalaries($run, $this->cash, [$run->lines->firstWhere('employee_id', $b->id)->id => '20000']);
        $range = ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $this->get(route('reports.salary-sheet', $range))->assertOk()->assertSee('28,000.00')->assertSee('48,000.00');
        $this->get(route('reports.salary-sheet', $range + ['department_id' => $b->department_id]))->assertSee('Bilal</a>', false)->assertDontSee('Ali</a>', false);
        $this->get(route('reports.salary-sheet', $range + ['employee_id' => $a->id]))->assertDontSee('Bilal</a>', false);
        $this->get(route('reports.department-cost', $range))->assertOk()->assertSee('Reporting')->assertSee('50,000.00');
        $this->get(route('reports.loan-ledger'))->assertOk()->assertSee('Agrees with')->assertSee('3,000.00');
        foreach (['salary-sheet', 'department-cost', 'loan-ledger'] as $report) {
            $this->get(route("reports.{$report}", $range + ['format' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringContainsString('Total', $this->get(route("reports.{$report}", $range + ['format' => 'csv']))->streamedContent());
        }
        $this->get(route('payroll.payslips', $run))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('payroll.payslips', ['run' => $run, 'line' => 999999]))->assertNotFound();
        foreach ([route('payroll.index'), route('payroll.create'), route('employee-loans.create'), route('employee-loans.create', ['kind' => 'advance']), route('salary.index')] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('salary.create'))->assertRedirect(route('payroll.create'));
    }

    public function test_stored_totals_agree_with_the_components(): void
    {
        $this->employee('Ali', '33333.33', ['joining_date' => '2026-10-07']);
        $e = $this->employee('Bilal', '47111.11');
        $this->summary($e, '2026-10', absent: '2.5', late: '77');
        $run = $this->payroll('2026-10');
        foreach ($run->lines as $line) {
            $sum = fn (bool $earning) => Money::sum($line->components->filter(fn ($p) => $p->isEarning() === $earning)->pluck('amount')->all());
            $this->assertSame([$line->earnings, $line->deductions, $line->net], [$sum(true), $sum(false), Money::sub($sum(true), $sum(false))]);
        }
        $this->assertSame([$run->earnings, $run->deductions, $run->net], array_map(fn ($c) => Money::sum($run->lines->pluck($c)->all()), ['earnings', 'deductions', 'net']));
    }
}
