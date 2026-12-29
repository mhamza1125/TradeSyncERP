<?php

namespace Tests\Feature\Ui;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsInspections;
use Tests\TestCase;

/** The dashboard shows only what the signed-in user may open; nothing about other areas or people. */
class DashboardFollowsPermissionsTest extends TestCase
{
    use BuildsInspections, RefreshDatabase;

    public function test_a_samples_only_user_sees_samples_and_nothing_else(): void
    {
        $this->actingAs($this->userWithPermissions('samples.index'));

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Active Samples')->assertSee('Samples by Status')->assertSee('Overdue Samples')
            ->assertDontSee('Active Customers')->assertDontSee('Outstanding Receivables')->assertDontSee('Expenses This Month')
            ->assertDontSee('Finance Overview')->assertDontSee('Pending Inspections')->assertDontSee('Open Customer Orders')
            ->assertDontSee('Currently Online')->assertDontSee('Recent Activity');
    }

    public function test_a_finance_reports_user_sees_spending_but_no_operations(): void
    {
        $this->actingAs($this->userWithPermissions('finance-reports.index'));

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Expenses This Month')
            ->assertDontSee('Active Samples')->assertDontSee('Operations Alerts')->assertDontSee('Active Customers')->assertDontSee('Currently Online');
    }

    public function test_a_user_with_no_screens_gets_a_note_not_figures(): void
    {
        $this->actingAs($this->userWithoutRole());

        $this->get(route('dashboard'))->assertOk()->assertSee('Nothing to show here for your role yet')->assertDontSee('Active Samples');
    }

    public function test_only_administrators_see_who_is_online(): void
    {
        $this->actingAs($this->userWithRole('Admin'));
        $this->get(route('dashboard'))->assertOk()->assertSee('Currently Online');

        $this->actingAs($this->userWithRole('Lab Manager'));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Currently Online');
    }
}
