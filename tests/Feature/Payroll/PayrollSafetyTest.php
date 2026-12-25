<?php

namespace Tests\Feature\Payroll;

use App\Models\Account;
use App\Models\LeaveAdjustment;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Services\Hr\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsHr;
use Tests\Support\BuildsPayroll;
use Tests\TestCase;

/** Changes around a payroll that must not change what was, or will be, paid. */
class PayrollSafetyTest extends TestCase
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

    public function test_a_balance_read_after_waiting_for_a_lock_is_the_latest_one(): void
    {
        $this->assertSame('READ-COMMITTED', DB::selectOne(str_contains(DB::selectOne('SELECT VERSION() AS v')->v, 'MariaDB') ? 'SELECT @@tx_isolation AS i' : 'SELECT @@transaction_isolation AS i')->i);
    }

    public function test_two_approved_payrolls_cannot_both_take_the_same_instalment(): void
    {
        $e = $this->employee('Ali');
        $this->loan($e, '10000', '5000', '2026-10');
        $october = $this->payroll('2026-10');
        $november = $this->payroll('2026-11');
        foreach ([$october, $november] as $run) {
            $this->actingAs($this->approver)->post(route('documents.action', ['payroll', $run->id, 'approve']))->assertSessionHas('success');
        }
        $this->actingAs($this->approver)->post(route('documents.action', ['payroll', $october->id, 'post']))->assertSessionHas('success');
        // November was calculated with October's instalment still open.
        $this->post(route('documents.action', ['payroll', $november->id, 'post']))->assertSessionHas('error');
        $this->assertSame('Approved', $november->refresh()->doc_status);
        $this->assertPayrollAgrees();
    }

    public function test_values_typed_on_an_outdated_payroll_page_are_refused_not_lost(): void
    {
        $this->employee('Ali');
        $run = $this->payroll('2026-10');
        $line = $run->lines->first();
        $old = $line->components->firstWhere('kind', 'late')->id;
        $this->post(route('payroll.recalculate', $run))->assertSessionHas('success');
        $this->put(route('payroll.lines.update', $line), ['values' => [$old => ['entered' => '500', 'reason' => 'Late']]])->assertSessionHas('error');
        $this->assertSame('0.00', $line->refresh()->deductions);
    }

    public function test_attendance_outside_employment_is_not_counted(): void
    {
        $e = $this->employee('Ali');
        $this->post(route('attendance.day.save'), ['date' => '2026-10-28', 'rows' => [$e->id => ['status' => 'Absent']]])->assertSessionHas('success');
        $this->leave($e, 'Unpaid leave', '2026-10-29');
        $this->assertSame(['1.0', '1.0'], [($m = app(AttendanceService::class)->month($e, '2026-10'))['absent'], $m['unpaid_leave']]);
        $e->update(['leaving_date' => '2026-10-20']);
        $this->assertSame(['0.0', '0.0'], [($m = app(AttendanceService::class)->month($e, '2026-10'))['absent'], $m['unpaid_leave']]);

        // A summary has no dates, so it has to be corrected by hand.
        $b = $this->employee('Bilal');
        $this->post(route('attendance.month.save'), ['month' => '2026-10', 'rows' => [$b->id => ['present_days' => '26', 'absent_days' => '3']]])->assertSessionHas('success');
        $b->update(['leaving_date' => '2026-10-20']);
        $this->post(route('payroll.store'), ['month' => '2026-10', 'run_date' => '2026-10-31', 'employee_ids' => [$b->id]])->assertSessionHas('error');
    }

    public function test_leave_is_not_approved_over_a_monthly_summary(): void
    {
        $e = $this->employee('Ali');
        $this->summary($e, '2026-10', absent: '2');
        $this->expectExceptionMessage('monthly attendance summary for October 2026');
        $this->leave($e, 'Unpaid leave', '2026-10-05', '2026-10-06');
    }

    public function test_employment_dates_cannot_change_for_a_paid_month(): void
    {
        $e = $this->employee('Ali');
        $this->postDocument('payroll', $this->payroll('2026-10'));
        $save = fn (array $dates) => $this->put(route('masters.employees.update', $e), $this->asForm($dates + ['employee_name' => 'Ali', 'phone' => '000', 'joining_date' => '2026-01-01', 'leaving_date' => null, 'status' => 1,
            'department_id' => $e->department_id, 'designation_id' => $e->designation_id, 'employee_type' => 'PERMANENT']));

        $save(['leaving_date' => '2026-10-20'])->assertSessionHas('error');
        $save(['joining_date' => '2026-10-15'])->assertSessionHas('error');
        $save(['joining_date' => '2026-02-01'])->assertSessionHasNoErrors()->assertSessionHas('success'); // before the paid month
        $save(['leaving_date' => '2026-10-31'])->assertSessionHas('success'); // the full month that was paid
        $save(['leaving_date' => '2026-11-10'])->assertSessionHas('success');
        $save([])->assertSessionHas('success');
        $save(['leaving_date' => '2026-10-20'])->assertSessionHas('error');
        $this->assertNull($e->refresh()->leaving_date);

        $this->delete(route('masters.employees.destroy', $e))->assertSessionHas('error');
        $this->assertNotSoftDeleted($e);
        $new = $this->employee('No records');
        $this->delete(route('masters.employees.destroy', $new))->assertSessionHas('success');
        $this->assertSoftDeleted($new);
    }

    public function test_a_corrected_shift_also_corrects_days_already_entered(): void
    {
        $e = $this->employee('Ali');
        $nine = Shift::create(['name' => 'Nine', 'start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true]);
        $ten = Shift::create(['name' => 'Ten', 'start_time' => '10:00', 'end_time' => '18:00', 'is_active' => true]);
        $this->rule('shift_id', (string) $nine->id);
        $this->post(route('attendance.day.save'), ['date' => '2026-10-05', 'rows' => [$e->id => ['status' => 'Present', 'time_in' => '10:00', 'time_out' => '18:00']]])->assertSessionHas('success');
        $this->assertSame(60, app(AttendanceService::class)->month($e, '2026-10')['late_minutes']);
        $this->rule('shift_id', (string) $ten->id);
        $this->app->forgetInstance(AttendanceService::class);
        $this->assertSame(0, app(AttendanceService::class)->month($e, '2026-10')['late_minutes']);
        $this->get(route('attendance.day', ['date' => '2026-10-05']))->assertOk()->assertDontSee('60 min');
    }

    public function test_an_employee_in_a_posted_payroll_is_shown_but_does_not_block_the_sheet(): void
    {
        [$paid, $missed] = [$this->employee('Ali'), $this->employee('Bilal')];
        $run = $this->payroll('2026-10', [$paid]);
        $this->postDocument('payroll', $run);
        foreach (['attendance.day' => ['date' => '2026-10-05'], 'attendance.month' => ['month' => '2026-10']] as $route => $query) {
            $this->get(route($route, $query))->assertOk()->assertSee("In payroll {$run->number}")->assertDontSee("rows[{$paid->id}]", false)->assertSee("rows[{$missed->id}]", false);
        }
    }

    public function test_invalid_dates_and_amounts_are_refused_politely(): void
    {
        $e = $this->employee('Ali', '9999999999999.99');
        $this->get(route('attendance.day', ['date' => '2026-02-31']))->assertOk();
        $this->rule('daily_rate_days', '1');
        $this->rule('overtime', 'yes');
        $this->post(route('attendance.month.save'), ['month' => '2026-10', 'rows' => [$e->id => ['present_days' => '26', 'overtime_minutes' => '40000']]])->assertSessionHas('success');
        $this->post(route('payroll.store'), ['month' => '2026-10', 'run_date' => '2026-10-31', 'employee_ids' => [$e->id]])->assertSessionHas('error');
    }

    public function test_a_leave_type_with_an_adjustment_is_not_deleted(): void
    {
        $e = $this->employee('Ali');
        $type = LeaveType::create(['name' => 'Study', 'yearly_days' => 5, 'is_paid' => true, 'is_active' => true]);
        LeaveAdjustment::create(['employee_id' => $e->id, 'leave_type_id' => $type->id, 'year_start' => '2026-01-01', 'days' => '1', 'reason' => 'Agreed', 'created_by' => $this->admin->id]);
        $this->delete(route('hr-lists.destroy', ['leave-types', $type->id]))->assertSessionHas('error');
        $this->assertModelExists($type);
    }

    public function test_the_activity_log_shows_salary_changes_only_with_permission(): void
    {
        $e = $this->employee('Ali');
        $this->loan($e, '61234', '61234', '2026-10');
        $salary = DB::table('activity_log')->where('subject_type', $e->salaries()->first()->getMorphClass())->value('id');
        $this->get(route('activities.show', $salary))->assertOk();
        $this->get(route('activities.index', ['search' => '61234']))->assertOk()->assertSee('Employee Loan');

        $this->actingAs($this->userWith('activities.view'));
        $this->get(route('activities.show', $salary))->assertForbidden();
        $this->get(route('activities.index', ['search' => '61234']))->assertOk()->assertDontSee('Employee Loan')->assertDontSee('Voucher');
    }
}
