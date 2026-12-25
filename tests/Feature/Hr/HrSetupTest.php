<?php

namespace Tests\Feature\Hr;

use App\Models\AllowanceType;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Services\Hr\PayrollRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsHr;
use Tests\TestCase;

class HrSetupTest extends TestCase
{
    use BuildsAccounting, BuildsHr, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->setUpHr();
    }

    public function test_fault_21_old_text_and_salary_are_converted_without_losing_values(): void
    {
        // Rebuild the old state: text only, and both salary columns.
        $migration = require database_path('migrations/2026_12_25_000005_create_hr_tables.php');
        $row = ['designation' => 'Inspector', 'phone' => '0', 'joining_date' => '2025-03-10', 'status' => 1];
        $a = DB::table('employees')->insertGetId(['employee_name' => 'A', 'department' => 'QC', 'basic_salary' => '40000.50', 'salary' => '55000'] + $row);
        $b = DB::table('employees')->insertGetId(['employee_name' => 'B', 'department' => ' qc', 'basic_salary' => '0', 'salary' => '30000'] + $row);
        DB::table('departments')->delete();
        DB::table('designations')->delete();
        (new \ReflectionMethod($migration, 'convert'))->invoke($migration);

        $this->assertSame(1, Department::count());
        [$a, $b] = [Employee::find($a), Employee::find($b)];
        $this->assertSame([$a->department_id, ' qc'], [$b->department_id, $b->department], 'one list entry, original text kept');
        $this->assertSame('Inspector', Designation::sole()->name);
        $this->assertSame(['2025-03-10', '40000.50'], [$a->salaries->first()->effective_from->toDateString(), $a->salaries->first()->basic]);
        $this->assertCount(0, $b->salaries, 'the typed "salary" that payroll never used is not guessed to be the basic');
        $this->assertSame('55000.00', (string) $a->getRawOriginal('salary'));
    }

    public function test_employee_form_uses_the_lists_and_keeps_the_text_in_step(): void
    {
        $qc = Department::create(['name' => 'Quality']);
        $form = ['employee_name' => 'Sana', 'phone' => '1', 'department_id' => $qc->id, 'joining_date' => '2026-10-25', 'status' => 1];
        $this->get(route('masters.employees.create'))->assertOk()->assertSee('Quality');
        $this->post(route('masters.employees.store'), $form)->assertSessionHasNoErrors();
        $sana = Employee::query()->where('employee_name', 'Sana')->sole();
        $this->assertSame('Quality', $sana->department);
        $this->put(route('masters.employees.update', $sana), ['leaving_date' => '2026-10-01'] + $form)->assertSessionHasErrors('leaving_date');
        $this->put(route('hr-lists.update', ['departments', $qc->id]), ['name' => 'Quality Control', 'is_active' => 1])->assertSessionHas('success');
        $this->assertSame('Quality Control', $sana->fresh()->department);
        $this->delete(route('hr-lists.destroy', ['departments', $qc->id]))->assertSessionHas('error');
        $this->assertModelExists($qc);
    }

    public function test_lists_can_be_added_to_changed_and_removed_and_need_permission(): void
    {
        foreach (['departments' => ['name' => 'HR'], 'designations' => ['name' => 'Clerk'], 'shifts' => ['name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00'],
            'holidays' => ['holiday_date' => '2026-12-25', 'name' => 'Quaid Day'], 'leave-types' => ['name' => 'Hajj', 'yearly_days' => '30', 'is_paid' => 1]] as $list => $data) {
            $this->get(route('hr-lists.index', $list))->assertOk();
            $this->post(route('hr-lists.store', $list), $data)->assertSessionHasNoErrors();
            $this->post(route('hr-lists.store', $list), $data)->assertSessionHasErrors();
        }
        $this->put(route('hr-lists.update', ['shifts', Shift::query()->where('name', 'Night')->value('id')]), ['name' => 'Night', 'start_time' => '21:00:00', 'end_time' => '05:00', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->delete(route('hr-lists.destroy', ['holidays', Holiday::sole()->id]))->assertSessionHas('success');
        $this->delete(route('hr-lists.destroy', ['leave-types', LeaveType::query()->where('name', 'Hajj')->value('id')]))->assertSessionHas('success');
        $this->actingAs($this->userWith('employees.index'));
        $this->get(route('hr-lists.index', 'shifts'))->assertForbidden();
        $this->post(route('hr-lists.store', 'shifts'), [])->assertForbidden();
        $this->get(route('payroll-rules.edit'))->assertForbidden();
    }

    public function test_the_most_specific_payroll_rule_wins(): void
    {
        $e = $this->employee('Ali');
        $other = $this->employee('Bilal');
        $service = fn () => new PayrollRules;
        $this->assertSame('15', $service()->for($e)['grace_minutes']);
        $form = ['grace_minutes' => '10', 'weekly_off' => ['0', '6'], 'daily_rate_basis' => 'fixed', 'daily_rate_days' => '30', 'hours_per_day' => '8', 'late_method' => 'hourly',
            'lates_per_day' => '3', 'absence_deduction' => 'yes', 'overtime' => 'no', 'overtime_rate' => '1.5', 'negative_net' => 'carry'];
        $this->put(route('payroll-rules.update'), ['scope' => 'company', 'leave_year_start_month' => 1, 'rules' => $form])->assertSessionHasNoErrors();
        $this->put(route('payroll-rules.update'), ['scope' => 'department', 'scope_id' => $e->department_id, 'rules' => ['grace_minutes' => '20', 'late_method' => 'count']])->assertSessionHasNoErrors();
        $this->put(route('payroll-rules.update'), ['scope' => 'employee', 'scope_id' => $e->id, 'rules' => ['grace_minutes' => '30', 'weekly_off' => ['none']]])->assertSessionHasNoErrors();
        $rules = $service()->for($e);
        $this->assertSame(['30', 'count', 'none', '30'], [$rules['grace_minutes'], $rules['late_method'], $rules['weekly_off'], $rules['daily_rate_days']]);
        $this->assertSame(['20', '0,6'], [$service()->for($other)['grace_minutes'], $service()->for($other)['weekly_off']]);
        // Emptying a rule goes back to the level above.
        $this->put(route('payroll-rules.update'), ['scope' => 'employee', 'scope_id' => $e->id, 'rules' => ['grace_minutes' => '']])->assertSessionHasNoErrors();
        $this->assertSame('20', $service()->for($e)['grace_minutes']);
        $this->put(route('payroll-rules.update'), ['scope' => 'company', 'leave_year_start_month' => 1, 'rules' => ['daily_rate_days' => '0'] + $form])->assertSessionHasErrors('rules.daily_rate_days');
        foreach ([[], ['scope' => 'department', 'scope_id' => $e->department_id], ['scope' => 'employee', 'scope_id' => $e->id]] as $query) {
            $this->get(route('payroll-rules.edit', $query))->assertOk();
        }
    }

    public function test_salaries_are_dated_and_private(): void
    {
        $e = $this->employee('Ali', '30000', ['joining_date' => '2026-01-15']);
        $fuel = AllowanceType::create(['name' => 'Fuel', 'is_active' => true]);
        $url = route('employee-salaries.store', $e);
        $this->post($url, ['effective_from' => '2026-10-15', 'basic' => '1'])->assertSessionHasErrors('effective_from');
        $this->post($url, ['effective_from' => '2026-01-15', 'basic' => '1'])->assertSessionHasErrors('effective_from');
        $this->post($url, ['effective_from' => '2026-12-01', 'basic' => '50000', 'allowances' => [['allowance_type_id' => $fuel->id, 'kind' => 'percent', 'value' => '110']]])->assertSessionHasErrors();
        $this->post($url, ['effective_from' => '2026-12-01', 'basic' => '50000', 'allowances' => [['allowance_type_id' => $fuel->id, 'kind' => 'percent', 'value' => '10'], ['allowance_type_id' => '', 'kind' => 'fixed', 'value' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(['30000.00', '50000.00', '30000.00'], [$e->salaryOn('2026-11-30')->basic, $e->salaryOn('2026-12-31')->basic, $e->fresh()->currentSalary->basic]);
        $this->get(route('masters.employees.show', $e))->assertOk()->assertSee('50,000.00')->assertSee('Fuel');

        $this->actingAs($this->userWith('employees.index', 'employees.edit'));
        foreach ([route('masters.employees.show', $e), route('masters.employees.index'), route('masters.employees.edit', $e)] as $page) {
            $this->get($page)->assertOk()->assertDontSee('30,000')->assertDontSee('50,000');
        }
        $this->post($url, ['effective_from' => '2027-01-01', 'basic' => '1'])->assertForbidden();
        $this->delete(route('employee-salaries.destroy', [$e, $e->salaries->first()]))->assertForbidden();
    }
}
