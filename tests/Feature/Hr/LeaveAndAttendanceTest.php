<?php

namespace Tests\Feature\Hr;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSummary;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Hr\AttendanceService;
use App\Services\Hr\LeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsHr;
use Tests\TestCase;

class LeaveAndAttendanceTest extends TestCase
{
    use BuildsAccounting, BuildsHr, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->setUpHr();
    }

    private function type(string $name = 'Annual leave'): LeaveType
    {
        return LeaveType::query()->where('name', $name)->sole();
    }

    public function test_leave_counts_working_days_needs_another_approver_and_moves_the_balance(): void
    {
        $e = $this->employee('Ali');
        Holiday::create(['holiday_date' => '2026-11-10', 'name' => 'Iqbal Day']);
        // Fri 6 Nov to Wed 11 Nov: without Sunday 8 and the holiday on the 10th = 4 days.
        $this->post(route('leaves.store'), ['employee_id' => $e->id, 'leave_type_id' => $this->type()->id, 'from_date' => '2026-11-06', 'to_date' => '2026-11-11'])->assertSessionHasNoErrors();
        $request = LeaveRequest::sole();
        $this->assertSame(['4.0', 'Pending'], [$request->days, $request->status]);
        $balance = fn () => app(LeaveService::class)->balance($e, $this->type(), '2026-11-06');
        $this->assertSame('14.0', $balance());

        $this->post(route('leaves.decide', $request), ['action' => 'approve'])->assertSessionHas('error');
        $this->actingAs($this->approver)->post(route('leaves.decide', $request), ['action' => 'approve'])->assertSessionHas('success');
        $this->post(route('leaves.decide', $request), ['action' => 'approve'])->assertSessionHas('error');
        $this->assertSame('10.0', $balance());

        $this->post(route('leaves.store'), ['employee_id' => $e->id, 'leave_type_id' => $this->type()->id, 'from_date' => '2026-11-11', 'to_date' => '2026-11-12'])->assertSessionHas('error');
        $this->post(route('leaves.decide', $request), ['action' => 'cancel'])->assertSessionHasErrors('reason');
        $this->post(route('leaves.decide', $request), ['action' => 'cancel', 'reason' => 'Came back early'])->assertSessionHas('success');
        $this->assertSame('14.0', $balance());
        $this->get(route('leaves.index'))->assertOk()->assertSee('Came back early');
        $this->get(route('leaves.balances'))->assertOk()->assertSee('of 14');
    }

    public function test_paid_leave_cannot_exceed_the_balance_but_an_adjustment_helps(): void
    {
        $e = $this->employee('Ali');
        $this->leave($e, 'Sick leave', '2026-10-01', '2026-10-09'); // 8 working days: all of it
        $this->post(route('leaves.store'), ['employee_id' => $e->id, 'leave_type_id' => $this->type('Sick leave')->id, 'from_date' => '2026-11-02', 'to_date' => '2026-11-02', 'half_day' => 1]);
        $request = LeaveRequest::query()->where('status', 'Pending')->sole();
        $this->actingAs($this->approver);
        $this->post(route('leaves.decide', $request), ['action' => 'approve'])->assertSessionHas('error');
        $this->post(route('leaves.adjust'), ['employee_id' => $e->id, 'leave_type_id' => $this->type('Sick leave')->id, 'days' => '2', 'reason' => 'Brought forward'])->assertSessionHasNoErrors();
        $this->post(route('leaves.decide', $request), ['action' => 'approve'])->assertSessionHas('success');
        $this->assertSame('1.5', app(LeaveService::class)->balance($e, $this->type('Sick leave'), '2026-11-02'));
        $this->actingAs($this->userWith('leaves.index', 'leaves.create'));
        $this->post(route('leaves.decide', $request), ['action' => 'cancel', 'reason' => 'no'])->assertForbidden();
    }

    public function test_leave_is_refused_outside_employment_across_years_and_on_days_off(): void
    {
        $e = $this->employee('Ali', extra: ['joining_date' => '2026-03-01', 'leaving_date' => '2027-06-30']);
        foreach ([['2026-02-20', '2026-03-05'], ['2026-12-30', '2027-01-04'], ['2026-11-08', '2026-11-08']] as [$from, $to]) {
            $this->post(route('leaves.store'), ['employee_id' => $e->id, 'leave_type_id' => $this->type()->id, 'from_date' => $from, 'to_date' => $to])->assertSessionHas('error');
        }
        $this->assertSame(0, LeaveRequest::count());
    }

    public function test_daily_attendance_counts_lateness_after_the_grace_time(): void
    {
        [$a, $b, $c] = [$this->employee('Ali'), $this->employee('Bilal'), $this->employee('Careem')];
        $this->get(route('attendance.day', ['date' => '2026-11-18']))->assertOk()->assertSee('Ali');
        $rows = [$a->id => ['status' => 'Present', 'time_in' => '09:15', 'time_out' => '17:00'], $b->id => ['status' => 'Present', 'time_in' => '09:16:00', 'time_out' => '18:30'], $c->id => ['status' => 'Half day']];
        $this->post(route('attendance.day.save'), ['date' => '2026-11-18', 'rows' => $rows])->assertSessionHasNoErrors()->assertSessionHas('success');
        $minutes = AttendanceRecord::query()->pluck('late_minutes', 'employee_id');
        $this->assertSame([0, 16, 0], [$minutes[$a->id], $minutes[$b->id], $minutes[$c->id]], '15 minutes is within the grace time, 16 counts in full');
        $this->assertSame('manual', AttendanceRecord::query()->first()->source);
        $this->assertSame('0.5', app(AttendanceService::class)->month($c, '2026-11')['absent']);

        // Saving again changes the same record; an empty status removes it.
        $rows[$b->id]['time_in'] = '09:00';
        $rows[$c->id]['status'] = '';
        $this->post(route('attendance.day.save'), ['date' => '2026-11-18', 'rows' => $rows]);
        $this->assertSame(2, AttendanceRecord::count());
        $this->assertSame(0, (int) AttendanceRecord::query()->sum('late_minutes'));
        $this->post(route('attendance.day.save'), ['date' => '2026-11-21', 'rows' => $rows])->assertSessionHasErrors('date');
        $this->actingAs($this->userWith('attendance.index'))->post(route('attendance.day.save'), ['date' => '2026-11-18', 'rows' => $rows])->assertForbidden();
    }

    public function test_a_month_is_entered_daily_or_as_a_summary_never_both(): void
    {
        [$a, $b] = [$this->employee('Ali'), $this->employee('Bilal')];
        $this->post(route('attendance.day.save'), ['date' => '2026-10-05', 'rows' => [$a->id => ['status' => 'Absent']]])->assertSessionHas('success');
        $summary = ['present_days' => '24', 'absent_days' => '2', 'late_minutes' => '90', 'late_count' => '3'];
        $this->post(route('attendance.month.save'), ['month' => '2026-10', 'rows' => [$a->id => $summary]])->assertSessionHas('error');
        $this->post(route('attendance.month.save'), ['month' => '2026-10', 'rows' => [$b->id => $summary]])->assertSessionHas('success');
        $this->post(route('attendance.day.save'), ['date' => '2026-10-06', 'rows' => [$b->id => ['status' => 'Present']]])->assertSessionHas('error');
        $this->get(route('attendance.month', ['month' => '2026-10']))->assertOk()->assertSee('From daily attendance');
        $data = app(AttendanceService::class)->months([$a->id, $b->id], '2026-10');
        $this->assertSame(['daily', '1.0', 'summary', '2.0', 90], [$data[$a->id]['entered'], $data[$a->id]['absent'], $data[$b->id]['entered'], $data[$b->id]['absent'], $data[$b->id]['late_minutes']]);

        $this->post(route('attendance.month.save'), ['month' => '2026-10', 'rows' => [$b->id => ['present_days' => '30', 'absent_days' => '2']]])->assertSessionHas('error');
        $this->post(route('attendance.month.save'), ['month' => '2026-10', 'rows' => [$b->id => ['present_days' => '']]])->assertSessionHas('success');
        $this->assertSame(0, AttendanceSummary::count());
    }

    public function test_approved_leave_fills_the_attendance(): void
    {
        $e = $this->employee('Ali');
        $this->post(route('attendance.day.save'), ['date' => '2026-11-03', 'rows' => [$e->id => ['status' => 'Absent']]]);
        $this->post(route('attendance.day.save'), ['date' => '2026-11-04', 'rows' => [$e->id => ['status' => 'Present']]]);
        $this->leave($e, 'Unpaid leave', '2026-11-02', '2026-11-03');
        $month = app(AttendanceService::class)->month($e, '2026-11');
        $this->assertSame(['0.0', '2.0', '0.0', '1.0'], [$month['absent'], $month['unpaid_leave'], $month['paid_leave'], $month['present']], 'the leave replaces the absence on the 3rd');
        $this->post(route('attendance.day.save'), ['date' => '2026-11-02', 'rows' => [$e->id => ['status' => 'Present']]])->assertSessionHas('error');
        $this->post(route('leaves.store'), ['employee_id' => $e->id, 'leave_type_id' => $this->type()->id, 'from_date' => '2026-11-04', 'to_date' => '2026-11-04']);
        $this->actingAs($this->approver)->post(route('leaves.decide', LeaveRequest::query()->where('status', 'Pending')->sole()), ['action' => 'approve'])->assertSessionHas('error');
        $this->get(route('attendance.day', ['date' => '2026-11-02']))->assertOk()->assertSee('On leave: Unpaid leave');
    }
}
