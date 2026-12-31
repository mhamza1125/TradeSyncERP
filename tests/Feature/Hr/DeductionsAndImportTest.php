<?php

namespace Tests\Feature\Hr;

use App\Models\Account;
use App\Models\AttendanceRecord;
use App\Models\DeductionType;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\Shift;
use App\Services\Hr\AttendanceImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\AccessFile;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsHr;
use Tests\Support\BuildsPayroll;
use Tests\TestCase;

/** Deductions for broken company rules, and attendance from the machine's file. */
class DeductionsAndImportTest extends TestCase
{
    use BuildsAccounting, BuildsHr, BuildsPayroll, RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->setUpHr();
        $this->cash = $this->moneyAccount('Main Cash', 'Cash', '1000000');
        Storage::fake('local');
    }

    private function deductionRule(string $name, string $basis, string $value): DeductionType
    {
        $this->post(route('hr-lists.store', 'deduction-types'), ['name' => $name, 'basis' => $basis, 'default_value' => $value])->assertSessionHasNoErrors();

        return DeductionType::query()->where('name', $name)->sole();
    }

    private function deduct(Employee $e, DeductionType $type, string $date, array $extra = []): EmployeeDeduction
    {
        $this->post(route('employee-deductions.store'), $extra + ['employee_id' => $e->id, 'deduction_type_id' => $type->id, 'incident_date' => $date])->assertSessionHasNoErrors()->assertSessionHas('success');

        return EmployeeDeduction::query()->latest('id')->first();
    }

    public function test_the_agreed_rules_are_there_to_start_with_and_stay_editable(): void
    {
        $this->assertSame(['Not wearing uniform' => '200.00', 'Damaged goods' => '1000.00', 'Left without permission' => '0.50'], DeductionType::query()->orderBy('id')->pluck('default_value', 'name')->map(fn ($v) => (string) $v)->all());
        DeductionType::query()->where('name', 'Damaged goods')->sole()->delete();
        $this->setUpHr(); // running the seeder again adds nothing back
        $this->assertSame(2, DeductionType::count());
    }

    // ─── Deductions ────────────────────────────────────────────────────────────

    public function test_payroll_takes_each_recorded_deduction_once(): void
    {
        $e = $this->employee('Ali', '30000');
        [$late, $damage] = [$this->deductionRule('Late report', 'fixed', '500'), $this->deductionRule('No uniform', 'days', '0.5')];
        $this->deduct($e, $late, '2026-10-05');
        $this->deduct($e, $damage, '2026-10-06');
        $this->deduct($e, $late, '2026-11-02');

        $run = $this->payroll('2026-10');
        $this->assertSame([['Late report (05 Oct)', '500.00'], ['No uniform (06 Oct)', '500.00']], $run->lines->first()->components->where('kind', 'penalty')->map(fn ($c) => [$c->label, $c->amount])->values()->all()); // half of 1,000 a day
        $entry = $this->postDocument('payroll', $run);
        $this->assertSame(['5110 D 30000.00', '4910 C 1000.00', '2130 C 29000.00'], $this->linesOf($entry));
        $this->get(route('payroll.sheet', $run))->assertOk();
        $this->get(route('payroll.payslips', $run))->assertOk();

        $november = $this->payroll('2026-11');
        $this->assertSame(['Late report (02 Nov)'], $november->lines->first()->components->where('kind', 'penalty')->pluck('label')->all());
        $this->assertPayrollAgrees();
    }

    public function test_a_deduction_recorded_after_the_months_payroll_waits_for_the_next(): void
    {
        $e = $this->employee('Ali');
        $type = $this->deductionRule('Late report', 'fixed', '500');
        $this->postDocument('payroll', $this->payroll('2026-10'));
        $this->deduct($e, $type, '2026-10-30');
        $this->get(route('employee-deductions.index', ['state' => 'waiting']))->assertSee('Late report')->assertSee('Waiting for payroll');
        $this->assertSame('500.00', $this->payroll('2026-11')->lines->first()->total('penalty'));
    }

    public function test_a_deduction_changes_the_payroll_only_through_a_recalculation(): void
    {
        $e = $this->employee('Ali');
        $type = $this->deductionRule('Late report', 'fixed', '500');
        $run = $this->payroll('2026-10');
        $d = $this->deduct($e, $type, '2026-10-05');
        // The draft no longer shows everything, so it can't be approved as it is.
        $this->actingAs($this->approver)->post(route('documents.action', ['payroll', $run->id, 'approve']))->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('payroll.recalculate', $run))->assertSessionHas('success');
        $this->postDocument('payroll', $run->refresh());
        $this->post(route('employee-deductions.cancel', $d), ['reason' => 'Mistake'])->assertSessionHas('error');

        $this->reverseDocument('payroll', $run->refresh(), '2026-11-20')->assertSessionHas('success');
        $this->post(route('employee-deductions.cancel', $d), ['reason' => 'Mistake'])->assertSessionHas('success');
        $this->assertSame('0.00', $this->payroll('2026-10')->lines->first()->total('penalty'));
    }

    public function test_what_the_pay_cannot_cover_is_carried_forward_and_it_can_be_waived(): void
    {
        $e = $this->employee('Ali', '1000');
        $type = $this->deductionRule('Damage', 'fixed', '1500');
        $this->deduct($e, $type, '2026-10-05');
        $run = $this->payroll('2026-10');
        $this->assertSame(['0.00', '500.00'], [$run->lines->first()->net, $run->lines->first()->carried_forward]);
        $part = $run->lines->first()->components->firstWhere('kind', 'penalty');
        $this->put(route('payroll.lines.update', $run->lines->first()), ['values' => [$part->id => ['entered' => '0', 'reason' => 'Waived']]])->assertSessionHas('success');
        $this->assertSame('1000.00', $run->lines->first()->refresh()->net);
        $this->post(route('payroll.recalculate', $run));
        $this->assertSame('1000.00', $run->lines->first()->refresh()->net);
    }

    public function test_deductions_are_checked_and_need_their_permission(): void
    {
        $e = $this->employee('Ali', extra: ['joining_date' => '2026-06-01']);
        $type = $this->deductionRule('Late report', 'fixed', '500');
        $post = fn (array $x) => $this->post(route('employee-deductions.store'), $x + ['employee_id' => $e->id, 'deduction_type_id' => $type->id, 'incident_date' => '2026-10-05']);
        $post(['incident_date' => '2027-01-01'])->assertSessionHasErrors('incident_date');
        $post(['value' => '-5'])->assertSessionHasErrors('value');
        $post(['incident_date' => '2026-05-01'])->assertSessionHas('error');
        $post(['value' => '750', 'note' => 'Second time'])->assertSessionHas('success');
        $this->assertSame('750.00', EmployeeDeduction::query()->sole()->value);
        $this->delete(route('hr-lists.destroy', ['deduction-types', $type->id]))->assertSessionHas('error');

        $this->actingAs($this->userWith('employee-deductions.index'));
        $this->get(route('employee-deductions.index'))->assertOk()->assertDontSee('Record a deduction');
        $post([])->assertForbidden();
        $this->actingAs($this->userWith('employees.index'))->get(route('employee-deductions.index'))->assertForbidden();
    }

    // ─── Attendance machine ────────────────────────────────────────────────────

    private function upload(string $content, string $name = 'attlog.dat'): TestResponse
    {
        return $this->post(route('attendance.import.store'), ['file' => UploadedFile::fake()->createWithContent($name, $content)]);
    }

    private function import(array $people, array $extra = []): TestResponse
    {
        $rows = [];
        foreach ($people as $code => $e) {
            $rows[] = ['code' => (string) $code, 'employee_id' => $e?->id];
        }

        return $this->post(route('attendance.import.save'), $extra + ['from' => '2026-10-05', 'to' => '2026-10-08', 'mark_absent' => 0, 'people' => $rows]);
    }

    public function test_a_zkteco_file_becomes_daily_attendance(): void
    {
        [$ali, $bilal] = [$this->employee('Ali'), $this->employee('Bilal')];
        $nine = Shift::create(['name' => 'Nine', 'start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true]);
        $this->rule('shift_id', (string) $nine->id);
        $this->post(route('attendance.day.save'), ['date' => '2026-10-06', 'rows' => [$ali->id => ['status' => 'Absent']]])->assertSessionHas('success'); // by hand
        $this->upload("      001\t2026-10-05 09:40:11\t1\t0\t1\t0\r\n1\t2026-10-05 13:00:00\t1\t0\t1\t0\r\n1\t2026-10-05 17:05:59\t1\t1\t1\t0\r\n1\t2026-10-06 09:00:00\t1\t0\r\n2\t2026-10-05 08:55:00\t1\t0\r\n7\t2026-10-05 08:55:00\t1\t0\r\ngarbage\r\n")
            ->assertRedirect(route('attendance.import.review'));
        $this->get(route('attendance.import.review'))->assertOk()->assertSee('1 lines could not be read')->assertSee('Mon 05 Oct 2026');
        $this->assertSame(1, AttendanceRecord::count()); // nothing saved yet

        $this->import(['1' => $ali, '2' => $bilal, '7' => null], ['mark_absent' => 1])->assertSessionHas('success', '2 days at work and 1 absences saved. 1 days have only one punch: check them on the daily sheet. Left as they were: 1 entered by hand.');
        $day = AttendanceRecord::query()->where(['employee_id' => $ali->id, 'work_date' => '2026-10-05'])->sole();
        $this->assertSame(['Present', '09:40', '17:05', 40, 'device'], [$day->status, substr($day->time_in, 0, 5), substr($day->time_out, 0, 5), $day->late_minutes, $day->source]);
        $this->assertSame('Absent', AttendanceRecord::query()->where(['employee_id' => $ali->id, 'work_date' => '2026-10-06'])->sole()->status);
        $this->assertSame(['1', '2'], [$ali->refresh()->attendance_code, $bilal->refresh()->attendance_code]);

        // The same file again changes nothing and doubles nothing.
        $count = AttendanceRecord::count();
        $this->upload("1\t2026-10-05 09:40:11\t1\t0\r\n");
        $this->get(route('attendance.import.review'))->assertSee('selected>Ali', false);
        $this->import(['1' => $ali])->assertSessionHas('success');
        $this->assertSame($count, AttendanceRecord::count());
    }

    public function test_csv_files_with_headings_and_day_first_dates_are_read(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "Name,AC-No.,Date,Time\n\"Khan, Ali\",12,05/10/2026,9:05 AM\n\"Khan, Ali\",12,05/10/2026,5:30 PM\n");
        $data = app(AttendanceImport::class)->read($file);
        unlink($file);
        $this->assertSame([12 => ['2026-10-05 09:05', '2026-10-05 17:30']], $data['punches']);
        $this->assertSame(0, $data['unread']);
    }

    public function test_leave_summaries_and_approved_payrolls_are_left_alone(): void
    {
        [$away, $summed, $paid] = [$this->employee('Away'), $this->employee('Summed'), $this->employee('Paid')];
        $this->leave($away, 'Unpaid leave', '2026-10-05', '2026-10-08');
        $this->post(route('attendance.month.save'), ['month' => '2026-10', 'rows' => [$summed->id => ['present_days' => '20']]])->assertSessionHas('success');
        $this->postDocument('payroll', $this->payroll('2026-10', [$paid]));
        $this->upload("1\t2026-10-05 09:00:00\n2\t2026-10-05 09:00:00\n3\t2026-10-05 09:00:00\n");
        $this->import(['1' => $away, '2' => $summed, '3' => $paid])->assertSessionHas('success');
        $this->assertSame(0, AttendanceRecord::count());
        foreach (['on approved leave', 'monthly summary', 'approved payroll'] as $why) {
            $this->assertStringContainsString($why, session('success'));
        }
    }

    public function test_a_night_shift_ends_on_the_day_it_started(): void
    {
        $e = $this->employee('Guard');
        $this->rule('shift_id', (string) Shift::create(['name' => 'Night', 'start_time' => '20:00', 'end_time' => '06:00', 'is_active' => true])->id);
        $this->app->forgetInstance(AttendanceImport::class);
        $this->upload("5\t2026-10-05 19:58:00\n5\t2026-10-06 06:02:00\n");
        $this->import(['5' => $e])->assertSessionHas('success');
        $day = AttendanceRecord::query()->sole();
        $this->assertSame(['2026-10-05', '19:58', '06:02', 0], [$day->work_date->toDateString(), substr($day->time_in, 0, 5), substr($day->time_out, 0, 5), $day->late_minutes]);
    }

    public function test_one_punch_in_the_evening_is_leaving_not_hours_of_lateness(): void
    {
        $e = $this->employee('Ali');
        $this->rule('shift_id', (string) Shift::create(['name' => 'Day', 'start_time' => '08:00', 'end_time' => '16:30', 'is_active' => true])->id);
        $this->upload("1\t2026-10-05 16:35:00\n1\t2026-10-06 07:58:00\n1\t2026-10-06 07:58:30\n1\t2026-10-07 08:00:00\n1\t2026-10-07 16:40:00\n");
        $this->import(['1' => $e])->assertSessionHas('success', '3 days at work and 0 absences saved. 2 days have only one punch: check them on the daily sheet.');
        $days = AttendanceRecord::query()->orderBy('work_date')->get()->map(fn ($r) => [$r->time_in ? substr($r->time_in, 0, 5) : null, $r->time_out ? substr($r->time_out, 0, 5) : null, $r->late_minutes, $r->note])->all();
        $this->assertSame([[null, '16:35', 0, 'Only one punch: no time in'], ['07:58', null, 0, 'Only one punch: no time out'], ['08:00', '16:40', 0, null]], $days);
    }

    public function test_nobody_is_absent_on_a_day_without_any_punch(): void
    {
        [$ali, $bilal] = [$this->employee('Ali'), $this->employee('Bilal')];
        // 5 and 7 October were worked, on the 6th the company was closed.
        $this->upload("1\t2026-10-05 09:00:00\n1\t2026-10-05 17:00:00\n1\t2026-10-07 09:00:00\n1\t2026-10-07 17:00:00\n2\t2026-10-05 09:00:00\n2\t2026-10-05 17:00:00\n");
        $this->get(route('attendance.import.review', ['from' => '2026-10-05', 'to' => '2026-10-07']))->assertOk()->assertSee('Nobody punched on these working days: Tue 06 Oct 2026');
        $this->import(['1' => $ali, '2' => $bilal], ['mark_absent' => 1])->assertSessionHas('success', '3 days at work and 1 absences saved.');
        $this->assertSame([[$bilal->id, '2026-10-07']], AttendanceRecord::query()->where('status', 'Absent')->get()->map(fn ($r) => [$r->employee_id, $r->work_date->toDateString()])->all());
    }

    public function test_the_attendance_softwares_own_database_is_read(): void
    {
        $e = $this->employee('Ali Raza');
        $file = AccessFile::make([
            'USERINFO' => [['USERID' => 4, 'Badgenumber' => 10, 'Name' => 10], [[41, '7', 'ALI RAZA'], [42, '008', 'Someone else']]],
            'CHECKINOUT' => [['USERID' => 4, 'CHECKTIME' => 8, 'SENSORID' => 10], [[41, '2026-10-05 08:01:13', '1'], [41, '2026-10-05 16:44:59', null], [42, '2026-10-05 09:00:00', '1'], [99, '2026-10-05 09:00:00', '1']]],
        ]);
        $this->upload($file, 'att2000.mdb')->assertRedirect(route('attendance.import.review'));
        // The number in the software (7) is what counts, not its internal id, and the same name is matched by itself.
        $this->get(route('attendance.import.review'))->assertOk()->assertSee('Someone else')->assertSee('1 lines could not be read')->assertSee('selected>Ali Raza', false);
        $kept = json_decode(Storage::disk('local')->get("attendance-imports/{$this->admin->id}.json"), true);
        $this->assertSame([7 => ['2026-10-05 08:01', '2026-10-05 16:44'], 8 => ['2026-10-05 09:00']], $kept['punches']);
        $this->import(['7' => $e, '8' => null])->assertSessionHas('success');
        $this->assertSame('08:01', substr(AttendanceRecord::query()->sole()->time_in, 0, 5));

        $this->upload(AccessFile::make(['Other' => [['Id' => 4], [[1]]]]), 'other.mdb')->assertSessionHas('error');
    }

    public function test_damaged_access_files_are_refused(): void
    {
        $this->upload("\0\1\0\0Standard Jet DB\0\1".str_repeat("\0", 5000), 'att2000.mdb')->assertSessionHas('error');
        $this->upload("\0\1\0\0Standard Jet DB\0\1".random_bytes(40000), 'att2000.mdb')->assertSessionHas('error');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_bad_files_and_missing_permission_are_refused(): void
    {
        $this->upload('hello')->assertSessionHas('error');
        $this->upload('x', 'attendance.xlsx')->assertSessionHasErrors('file');
        $e = $this->employee('Ali');
        $this->upload("1\t2026-10-05 09:00:00\n2\t2026-10-05 09:00:00\n");
        $this->import(['1' => $e, '2' => $e])->assertSessionHas('error');
        $this->import(['1' => $e], ['from' => '2025-01-01'])->assertSessionHas('error');
        $this->actingAs($this->userWith('attendance.index'));
        $this->get(route('attendance.import'))->assertForbidden();
        $this->upload("1\t2026-10-05 09:00:00\n")->assertForbidden();
    }
}
