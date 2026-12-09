<?php

namespace Tests\Feature;

use App\Models\DailyPerformanceEvaluation;
use App\Models\Employee;
use App\Models\HrDepartment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrAnalyticsDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('h', 32))]);
        config(['app.timezone' => 'Africa/Lagos']);
        Carbon::setTestNow('2026-12-09 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'approved']);
    }

    private function employee(string $identifier, string $company, ?HrDepartment $department = null): Employee
    {
        return Employee::create([
            'employee_id' => 'DASH-'.$identifier,
            'company' => $company,
            'first_name' => 'Dashboard',
            'last_name' => $identifier,
            'department_id' => $department?->id,
            'employment_status' => 'active',
            'employment_type' => 'full_time',
            'confirmation_status' => 'confirmed',
            'daily_reporting_required' => true,
        ]);
    }

    public function test_hr_must_select_one_company_and_company_data_remains_separate(): void
    {
        $hr = $this->user('hr');
        $artsci = $this->employee('ARTSCI-PRIVATE', 'ARTSCI');
        $afc = $this->employee('AFC-PRIVATE', 'AFC');

        $this->actingAs($hr)->get(route('admin.hr.analytics.index'))
            ->assertOk()
            ->assertSee('Select ARTSCI or AFC to load its analytics')
            ->assertDontSee($artsci->employee_id)
            ->assertDontSee($afc->employee_id);

        $this->get(route('admin.hr.analytics.index', ['company' => 'ARTSCI']))
            ->assertOk()
            ->assertViewHas('data', fn (array $data) => $data['scope']['company'] === 'ARTSCI' && $data['scope']['employee_count'] === 1)
            ->assertSee($artsci->employee_id)
            ->assertDontSee($afc->employee_id);

        $this->get(route('admin.hr.analytics.index', ['company' => 'AFC']))
            ->assertOk()
            ->assertViewHas('data', fn (array $data) => $data['scope']['company'] === 'AFC' && $data['scope']['employee_count'] === 1)
            ->assertSee($afc->employee_id)
            ->assertDontSee($artsci->employee_id);
    }

    public function test_super_admin_can_view_combined_company_analytics(): void
    {
        $superAdmin = $this->user('super_admin');
        $this->employee('COMBINED-ARTSCI', 'ARTSCI');
        $this->employee('COMBINED-AFC', 'AFC');

        $this->actingAs($superAdmin)->get(route('admin.hr.analytics.index'))
            ->assertOk()
            ->assertSee('ARTSCI + AFC')
            ->assertViewHas('data', fn (array $data) => $data['scope']['company'] === null
                && $data['scope']['company_mode'] === 'combined'
                && $data['scope']['employee_count'] === 2);
    }

    public function test_general_admin_cannot_access_hr_analytics(): void
    {
        $this->actingAs($this->user('admin'))
            ->get(route('admin.hr.analytics.index', ['company' => 'ARTSCI']))
            ->assertForbidden();
    }

    public function test_department_and_employee_filters_are_validated_and_employee_view_is_private(): void
    {
        $hr = $this->user('hr');
        $department = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Research', 'is_active' => true]);
        $otherDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Operations', 'is_active' => true]);
        $employee = $this->employee('INDIVIDUAL', 'ARTSCI', $department);
        $otherEmployee = $this->employee('OTHER', 'ARTSCI', $otherDepartment);
        DailyPerformanceEvaluation::create([
            'employee_id' => $employee->id,
            'evaluating_user_id' => $hr->id,
            'evaluation_date' => '2026-12-08',
            'evaluated_at' => '2026-12-08 12:00:00',
            'teamwork' => 'Excellent',
            'comments' => 'Individual dashboard private comment marker',
        ]);

        $companyView = $this->actingAs($hr)->get(route('admin.hr.analytics.index', [
            'company' => 'ARTSCI', 'department_id' => $department->id,
        ]))->assertOk();
        $companyView->assertViewHas('data', fn (array $data) => $data['scope']['department_id'] === $department->id
            && $data['scope']['employee_count'] === 1);
        $companyView->assertDontSee('Individual dashboard private comment marker');

        $redirect = $this->get(route('admin.hr.analytics.index', [
            'company' => 'ARTSCI', 'department_id' => $department->id, 'employee_id' => $employee->id,
            'period' => 'weekly', 'date' => '2026-12-09',
        ]));
        $redirect->assertRedirect(route('admin.hr.analytics.employee', [
            'employee' => $employee->id, 'company' => 'ARTSCI', 'department_id' => $department->id,
            'period' => 'weekly', 'date' => '2026-12-09',
        ]));

        $individualView = $this->get(route('admin.hr.analytics.employee', [
            'employee' => $employee->id, 'company' => 'ARTSCI', 'department_id' => $department->id,
            'period' => 'weekly', 'date' => '2026-12-09',
        ]))->assertOk();
        $individualView->assertSee($employee->employee_id)
            ->assertSee('Individual dashboard private comment marker')
            ->assertDontSee($otherEmployee->employee_id)
            ->assertViewHas('data', fn (array $data) => $data['scope']['employee_id'] === $employee->id
                && $data['scope']['employee_count'] === 1);
    }

    public function test_cross_company_department_or_employee_filters_are_rejected(): void
    {
        $hr = $this->user('hr');
        $afcDepartment = HrDepartment::create(['company' => 'AFC', 'name' => 'AFC department', 'is_active' => true]);
        $afcEmployee = $this->employee('AFC-ONLY', 'AFC', $afcDepartment);

        $this->actingAs($hr)->get(route('admin.hr.analytics.index', [
            'company' => 'ARTSCI', 'department_id' => $afcDepartment->id,
        ]))->assertNotFound();

        $this->get(route('admin.hr.analytics.employee', [
            'employee' => $afcEmployee->id, 'company' => 'ARTSCI',
        ]))->assertNotFound();
    }

    public function test_weekly_monthly_views_render_trends_empty_states_and_mobile_layout(): void
    {
        $hr = $this->user('hr');
        $this->employee('EMPTY', 'ARTSCI');

        $weekly = $this->actingAs($hr)->get(route('admin.hr.analytics.index', [
            'company' => 'ARTSCI', 'period' => 'weekly', 'date' => '2026-12-09',
        ]))->assertOk();
        $weekly->assertSee('Weekly (Monday–Sunday)')
            ->assertSee('Daily trends')
            ->assertSee('Management observations')
            ->assertSee('Suggested follow-up')
            ->assertSee('grid-cols-1')
            ->assertSee('overflow-x-auto')
            ->assertViewHas('data', fn (array $data) => $data['period']['type'] === 'weekly'
                && count($data['daily_reporting']['trend']) === 7
                && $data['performance']['evaluation_count'] === 0);

        $monthly = $this->get(route('admin.hr.analytics.index', [
            'company' => 'ARTSCI', 'period' => 'monthly', 'date' => '2026-12-09',
        ]))->assertOk();
        $monthly->assertSee('Monthly')
            ->assertSee('No performance evaluations were recorded in this period')
            ->assertViewHas('data', fn (array $data) => $data['period']['type'] === 'monthly'
                && count($data['daily_reporting']['trend']) === 31);
    }

    public function test_empty_company_dataset_shows_unavailable_rates_without_inventing_findings(): void
    {
        $hr = $this->user('hr');

        $response = $this->actingAs($hr)->get(route('admin.hr.analytics.index', ['company' => 'ARTSCI']))->assertOk();

        $response->assertSee('No eligible employee-days were available')
            ->assertSee('No scheduled attendance days were available')
            ->assertSee('No follow-up recommendation is triggered')
            ->assertViewHas('data', fn (array $data) => $data['scope']['employee_count'] === 0
                && $data['daily_reporting']['eligible_employee_days'] === 0
                && $data['attendance']['scheduled_attendance_days'] === 0);
    }
}
