<?php

namespace Tests\Feature;

use App\Models\DailyPerformanceEvaluation;
use App\Models\Employee;
use App\Models\HrDepartment;
use App\Models\User;
use App\Services\HrAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrAnalyticsPdfExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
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
            'employee_id' => 'PDF-'.$identifier,
            'company' => $company,
            'first_name' => 'Pdf',
            'last_name' => $identifier,
            'department_id' => $department?->id,
            'employment_status' => 'active',
            'employment_type' => 'full_time',
            'confirmation_status' => 'confirmed',
            'daily_reporting_required' => true,
        ]);
    }

    private function assertPdf($response, string $period): void
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-', false);
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString($period, (string) $response->headers->get('Content-Disposition'));
    }

    public function test_hr_can_export_artsci_and_afc_separately(): void
    {
        $hr = $this->user('hr');
        $this->employee('ARTSCI', 'ARTSCI');
        $this->employee('AFC', 'AFC');

        $this->actingAs($hr);
        $this->assertPdf($this->get(route('admin.hr.analytics.export', ['company' => 'ARTSCI', 'period' => 'weekly', 'date' => '2026-12-09'])), 'weekly');
        $this->assertPdf($this->get(route('admin.hr.analytics.export', ['company' => 'AFC', 'period' => 'monthly', 'date' => '2026-12-09'])), 'monthly');
    }

    public function test_hr_cannot_export_combined_scope_and_general_admin_is_denied(): void
    {
        $this->actingAs($this->user('hr'))
            ->get(route('admin.hr.analytics.export'))
            ->assertForbidden();

        $this->actingAs($this->user('admin'))
            ->get(route('admin.hr.analytics.export', ['company' => 'ARTSCI']))
            ->assertForbidden();
    }

    public function test_super_admin_can_export_combined_analytics_and_empty_data(): void
    {
        $this->actingAs($this->user('super_admin'));

        $response = $this->get(route('admin.hr.analytics.export', ['period' => 'monthly', 'date' => '2026-12-09']));
        $this->assertPdf($response, 'monthly');
        $this->assertStringContainsString('artsci-afc', $response->headers->get('Content-Disposition'));
    }

    public function test_individual_export_enforces_employee_company_and_department_scope(): void
    {
        $hr = $this->user('hr');
        $artsciDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Artsci team', 'is_active' => true]);
        $afcDepartment = HrDepartment::create(['company' => 'AFC', 'name' => 'AFC team', 'is_active' => true]);
        $artsciEmployee = $this->employee('ARTSCI-PERSON', 'ARTSCI', $artsciDepartment);
        $afcEmployee = $this->employee('AFC-PERSON', 'AFC', $afcDepartment);

        $this->actingAs($hr)->get(route('admin.hr.analytics.employee.export', [
            'employee' => $artsciEmployee->id, 'company' => 'ARTSCI', 'department_id' => $artsciDepartment->id,
            'period' => 'weekly', 'date' => '2026-12-09',
        ]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->get(route('admin.hr.analytics.employee.export', [
            'employee' => $afcEmployee->id, 'company' => 'ARTSCI', 'period' => 'weekly', 'date' => '2026-12-09',
        ]))->assertNotFound();
        $this->get(route('admin.hr.analytics.export', [
            'company' => 'ARTSCI', 'department_id' => $afcDepartment->id, 'period' => 'weekly', 'date' => '2026-12-09',
        ]))->assertNotFound();
        $this->get(route('admin.hr.analytics.employee.export', [
            'employee' => $artsciEmployee->id, 'company' => 'ARTSCI', 'department_id' => $afcDepartment->id,
        ]))->assertNotFound();
    }

    public function test_company_export_excludes_evaluator_comments_and_individual_export_includes_them(): void
    {
        $hr = $this->user('hr');
        $employee = $this->employee('COMMENT-PRIVACY', 'ARTSCI');
        DailyPerformanceEvaluation::create([
            'employee_id' => $employee->id,
            'evaluating_user_id' => $hr->id,
            'evaluation_date' => '2026-12-08',
            'evaluated_at' => '2026-12-08 12:00:00',
            'teamwork' => 'Good',
            'comments' => 'Authorized individual comment PDF marker',
        ]);

        $this->actingAs($hr);
        $this->assertPdf($this->get(route('admin.hr.analytics.export', [
            'company' => 'ARTSCI', 'period' => 'weekly', 'date' => '2026-12-09',
        ])), 'weekly');
        $this->assertPdf($this->get(route('admin.hr.analytics.employee.export', [
            'employee' => $employee->id, 'company' => 'ARTSCI', 'period' => 'weekly', 'date' => '2026-12-09',
        ])), 'weekly');

        $service = app(HrAnalyticsService::class);
        $data = $service->weekly($hr, 'ARTSCI', null, $employee->id, '2026-12-09');
        $individualHtml = view('admin.hr.analytics.pdf.employee', [
            'data' => $data,
            'employee' => $employee,
            'insights' => ['observations' => [], 'recommendations' => []],
        ])->render();
        $this->assertStringContainsString('Authorized individual comment PDF marker', $individualHtml);

        $companyData = $service->weekly($hr, 'ARTSCI', null, null, '2026-12-09');
        $companyHtml = view('admin.hr.analytics.pdf.company', [
            'data' => $companyData,
            'insights' => ['observations' => [], 'recommendations' => []],
        ])->render();
        $this->assertStringNotContainsString('Authorized individual comment PDF marker', $companyHtml);
    }
}
