<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSetting;
use App\Models\DailyPerformanceEvaluation;
use App\Models\DailyReport;
use App\Models\DailyReportException;
use App\Models\Employee;
use App\Models\HrDepartment;
use App\Models\Shift;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\EmployeeTaskService;
use App\Services\HrAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HrAnalyticsServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        config(['app.timezone' => 'Africa/Lagos']);
        Carbon::setTestNow('2026-12-08 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'hr'): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'approved']);
    }

    private function employee(string $code, string $company = 'ARTSCI', array $attributes = []): Employee
    {
        return Employee::create(array_merge([
            'employee_id' => 'ANALYTICS-'.$code,
            'company' => $company,
            'first_name' => 'Analytics',
            'last_name' => $code,
            'employment_status' => 'active',
            'employment_type' => 'full_time',
            'confirmation_status' => 'confirmed',
        ], $attributes));
    }

    private function analytics(): HrAnalyticsService
    {
        return app(HrAnalyticsService::class);
    }

    public function test_weekly_and_monthly_periods_use_local_calendar_bounds_and_exclusive_end(): void
    {
        $hr = $this->user();
        $weekly = $this->analytics()->weekly($hr, 'ARTSCI', date: '2026-12-09');
        $monthly = $this->analytics()->monthly($hr, 'ARTSCI', date: '2026-12-09');

        $this->assertSame('2026-12-07', $weekly['period']['start_date']);
        $this->assertSame('2026-12-13', $weekly['period']['end_date']);
        $this->assertSame('2026-12-07T00:00:00+01:00', $weekly['period']['start_at']);
        $this->assertSame('2026-12-14T00:00:00+01:00', $weekly['period']['end_exclusive_at']);
        $this->assertSame('2026-12-01', $monthly['period']['start_date']);
        $this->assertSame('2026-12-31', $monthly['period']['end_date']);
        $this->assertSame('Africa/Lagos', $monthly['period']['timezone']);
    }

    public function test_reporting_uses_reporting_eligibility_exceptions_and_persisted_late_status(): void
    {
        AttendanceSetting::set('working_days', ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']);
        $hr = $this->user();
        $employee = $this->employee('REPORT', 'ARTSCI', [
            'employment_date' => '2026-12-09', 'daily_reporting_required' => true,
        ]);
        $otherCompany = $this->employee('OTHER', 'AFC', [
            'employment_date' => '2026-12-01', 'daily_reporting_required' => true,
        ]);
        DailyReport::create([
            'employee_id' => $employee->id, 'report_date' => '2026-12-09', 'status' => 'approved',
            'submitted_late' => true, 'submitted_at' => '2026-12-09 11:30:00',
        ]);
        $returnedReport = DailyReport::create([
            'employee_id' => $employee->id, 'report_date' => '2026-12-10', 'status' => 'returned',
            'submitted_late' => false, 'submitted_at' => '2026-12-10 09:00:00',
        ]);
        $returnedReport->update(['status' => 'submitted']); // Resubmission keeps the source submission timestamp/late flag.
        DailyReportException::create([
            'employee_id' => $employee->id, 'exception_date' => '2026-12-11',
            'exception_type' => 'leave', 'reason' => 'Approved leave', 'recorded_by' => $hr->id,
        ]);
        DailyReport::create([
            'employee_id' => $otherCompany->id, 'report_date' => '2026-12-09', 'status' => 'submitted',
            'submitted_late' => false, 'submitted_at' => '2026-12-09 09:00:00',
        ]);

        $result = $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-09');

        $this->assertSame(2, $result['daily_reporting']['eligible_employee_days']);
        $this->assertSame(2, $result['daily_reporting']['reports_submitted']);
        $this->assertSame(1, $result['daily_reporting']['late_submissions']);
        $this->assertSame(1, $result['daily_reporting']['approved']);
        $this->assertSame(0, $result['daily_reporting']['reports_not_submitted']);
        $this->assertSame(1, $result['daily_reporting']['awaiting_hr_review']);
        $this->assertSame(1, $result['daily_reporting']['status_counts']['submitted']);
        $this->assertSame('2026-12-09 11:30:00', $result['daily_reporting']['employee_history'][0]['submitted_at']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 09:00:00', $result['daily_reporting']['employee_history'][1]['submitted_at']->format('Y-m-d H:i:s'));
    }

    public function test_reporting_excludes_personal_off_days_and_does_not_treat_missing_as_submitted(): void
    {
        AttendanceSetting::set('working_days', ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']);
        $hr = $this->user();
        $linkedUser = $this->user('artsci_staff');
        $employee = $this->employee('OFFDAY', 'ARTSCI', [
            'user_id' => $linkedUser->id, 'employment_date' => '2026-12-07', 'daily_reporting_required' => true,
        ]);
        StaffProfile::create(['user_id' => $linkedUser->id, 'base_salary' => 0, 'off_days' => [1]]);

        $result = $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-09');

        $this->assertSame(4, $result['daily_reporting']['eligible_employee_days']);
        $this->assertSame(0, $result['daily_reporting']['reports_submitted']);
        $this->assertSame(4, $result['daily_reporting']['reports_not_submitted']);
    }

    public function test_attendance_counts_persisted_status_and_reports_missing_records_as_coverage_gaps(): void
    {
        AttendanceSetting::set('working_days', ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']);
        $hr = $this->user();
        $linkedUser = $this->user('artsci_staff');
        $employee = $this->employee('ATTEND', 'ARTSCI', [
            'user_id' => $linkedUser->id, 'employment_date' => '2026-12-08',
        ]);
        StaffProfile::create(['user_id' => $linkedUser->id, 'base_salary' => 0, 'off_days' => [0]]);
        AttendanceRecord::create([
            'user_id' => $linkedUser->id, 'attendance_date' => '2026-12-08',
            'check_in_at' => '2026-12-08 09:30:00', 'status' => 'late',
        ]);
        AttendanceRecord::create([
            'user_id' => $linkedUser->id, 'attendance_date' => '2026-12-09',
            'check_in_at' => '2026-12-09 10:00:00', 'status' => 'present',
        ]);
        AttendanceRecord::create([
            'user_id' => $linkedUser->id, 'attendance_date' => '2026-12-10', 'status' => 'absent',
        ]);
        AttendanceRecord::create([
            'user_id' => $linkedUser->id, 'attendance_date' => '2026-12-12',
            'check_in_at' => '2026-12-12 09:00:00', 'status' => 'present',
        ]);

        $result = $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-09');

        $this->assertSame(4, $result['attendance']['scheduled_attendance_days']);
        $this->assertSame(3, $result['attendance']['recorded_attendance_days']);
        $this->assertSame(1, $result['attendance']['present_days']);
        $this->assertSame(1, $result['attendance']['late_days']);
        $this->assertSame(1, $result['attendance']['confirmed_absence_days']);
        $this->assertSame(1, $result['attendance']['missing_attendance_records']);
        $this->assertSame(50.0, $result['attendance']['punctuality_percentage']);
        $this->assertSame(75.0, $result['attendance']['coverage_percentage']);
        $this->assertCount(3, $result['attendance']['employee_history']);
        $this->assertNotContains('2026-12-12', array_column($result['attendance']['employee_history'], 'attendance_date'));
    }

    public function test_saturday_is_scheduled_when_globally_configured_and_employee_joined_that_day(): void
    {
        AttendanceSetting::set('working_days', ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']);
        $hr = $this->user();
        $linkedUser = $this->user('artsci_staff');
        $shift = Shift::create([
            'name' => 'Saturday shift', 'resumption_time' => '09:00:00', 'closing_time' => '14:00:00',
            'department' => 'artsci',
        ]);
        $employee = $this->employee('SATURDAY-JOINER', 'ARTSCI', [
            'user_id' => $linkedUser->id, 'employment_date' => '2026-12-12',
        ]);
        StaffProfile::create([
            'user_id' => $linkedUser->id, 'base_salary' => 0, 'off_days' => [0],
            'shift_id' => $shift->id, 'custom_resumption_time' => '10:00:00',
        ]);
        AttendanceRecord::create([
            'user_id' => $linkedUser->id, 'attendance_date' => '2026-12-12',
            'check_in_at' => '2026-12-12 10:00:00', 'status' => 'present',
        ]);

        $result = $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-12');

        $this->assertSame(1, $result['attendance']['scheduled_attendance_days']);
        $this->assertSame(1, $result['attendance']['recorded_attendance_days']);
        $this->assertSame(100.0, $result['attendance']['coverage_percentage']);
        $this->assertSame('2026-12-12', $result['attendance']['employee_history'][0]['attendance_date']);
    }

    public function test_attendance_off_days_and_current_hr_exceptions_are_excluded_from_schedule(): void
    {
        AttendanceSetting::set('working_days', ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']);
        $hr = $this->user();
        $linkedUser = $this->user('artsci_staff');
        $employee = $this->employee('EXCUSED-DAYS', 'ARTSCI', [
            'user_id' => $linkedUser->id, 'employment_date' => '2026-12-07',
        ]);
        StaffProfile::create(['user_id' => $linkedUser->id, 'base_salary' => 0, 'off_days' => [3, 0]]);
        DailyReportException::create([
            'employee_id' => $employee->id, 'exception_date' => '2026-12-08',
            'exception_type' => 'approved_leave', 'reason' => 'Approved annual leave', 'recorded_by' => $hr->id,
        ]);
        AttendanceRecord::create([
            'user_id' => $linkedUser->id, 'attendance_date' => '2026-12-07', 'status' => 'absent',
        ]);
        AttendanceRecord::create([
            'user_id' => $linkedUser->id, 'attendance_date' => '2026-12-08',
            'check_in_at' => '2026-12-08 09:00:00', 'status' => 'present',
        ]);
        AttendanceRecord::create([
            'user_id' => $linkedUser->id, 'attendance_date' => '2026-12-10', 'status' => 'absent',
        ]);

        $result = $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-09');

        // Monday/Thursday/Friday are scheduled; Tuesday is excused and Wednesday/Sunday are personal off-days.
        $this->assertSame(3, $result['attendance']['scheduled_attendance_days']);
        $this->assertSame(2, $result['attendance']['recorded_attendance_days']);
        $this->assertSame(2, $result['attendance']['confirmed_absence_days']);
        $this->assertSame(1, $result['attendance']['missing_attendance_records']);
        $this->assertSame(0.0, $result['attendance']['punctuality_percentage']);
        $this->assertSame(66.67, $result['attendance']['coverage_percentage']);
    }

    public function test_performance_reports_categorical_distributions_without_scores_and_hides_details_in_company_scope(): void
    {
        $hr = $this->user();
        $employee = $this->employee('EVAL');
        DailyPerformanceEvaluation::create([
            'employee_id' => $employee->id, 'evaluating_user_id' => $hr->id,
            'evaluation_date' => '2026-12-08', 'evaluated_at' => '2026-12-08 12:00:00',
            'teamwork' => 'Excellent', 'punctuality' => 'Not Applicable', 'comments' => 'Private evaluator comment',
        ]);
        DailyPerformanceEvaluation::create([
            'employee_id' => $employee->id, 'evaluating_user_id' => $hr->id,
            'evaluation_date' => '2026-12-09', 'evaluated_at' => '2026-12-09 12:00:00',
            'teamwork' => null, 'punctuality' => 'Good',
        ]);

        $companyResult = $this->analytics()->weekly($hr, 'ARTSCI', date: '2026-12-09');
        $individualResult = $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-09');

        $this->assertSame(2, $companyResult['performance']['evaluation_count']);
        $this->assertSame(1, $companyResult['performance']['distributions']['teamwork']['outcomes']['Excellent']);
        $this->assertSame(1, $companyResult['performance']['distributions']['teamwork']['not_assessed']);
        $this->assertSame(1, $companyResult['performance']['distributions']['punctuality']['not_applicable']);
        $this->assertSame([], $companyResult['performance']['employee_history']);
        $this->assertSame('Private evaluator comment', $individualResult['performance']['employee_history'][0]['comments']);
        $this->assertArrayNotHasKey('score', $companyResult['performance']);
        $this->assertSame([], $companyResult['tasks']['employee_history']);
        $this->assertArrayNotHasKey('employees', $companyResult['scope']);
    }

    public function test_task_metrics_distinguish_assignment_episodes_completion_and_current_overdue(): void
    {
        $hr = $this->user();
        $employee = $this->employee('TASK');
        $service = app(EmployeeTaskService::class);
        $completed = $service->createTask($hr, [
            'title' => 'Completed task', 'description' => 'Done', 'priority' => 'normal', 'due_at' => '2026-12-08 11:00:00',
        ], [$employee->id]);
        $assignment = $completed->assignments()->firstOrFail();
        $service->transition($assignment, 'acknowledged', $hr);
        $service->transition($assignment, 'in_progress', $hr);
        $service->transition($assignment, 'completed', $hr, 'Completion note');

        $overdue = $service->createTask($hr, [
            'title' => 'Overdue task', 'description' => 'Open', 'priority' => 'high', 'due_at' => '2026-12-07 23:00:00',
        ], [$employee->id]);
        $openAssignment = $overdue->assignments()->firstOrFail();
        $service->transition($openAssignment, 'acknowledged', $hr);
        $service->transition($openAssignment, 'in_progress', $hr);
        $service->changeAssignments($overdue, [], $hr);

        $history = $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-08')['tasks'];

        $this->assertSame(2, $history['assignment_episodes_created']);
        $this->assertSame(1, $history['completed_assignment_episodes']);
        $this->assertSame(0, $history['current_overdue_assignments']);
        $this->assertSame(0, $history['current_outstanding_assignments']);
        $this->assertSame(1, $history['assignment_history_event_counts']['assignment_ended']);
        $this->assertNotEmpty($history['employee_history']);
        $this->assertSame('Completion note', collect($history['employee_history'])->firstWhere('status', 'completed')['completion_notes']);

        $reopened = $service->createTask($hr, [
            'title' => 'Still open', 'description' => 'Open and overdue', 'priority' => 'urgent', 'due_at' => '2026-12-07 23:00:00',
        ], [$employee->id]);
        $current = $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-08')['tasks'];
        $this->assertSame(1, $current['current_overdue_assignments']);
        $this->assertSame(1, $current['current_outstanding_assignments']);
        $this->assertSame($reopened->id, $current['employee_history'][2]['task_id']);

        $secondEmployee = $this->employee('TASK-SECOND');
        $multiEpisode = $service->createTask($hr, [
            'title' => 'Reassigned twice', 'description' => 'Track episodes', 'priority' => 'normal', 'due_at' => null,
        ], [$employee->id]);
        $service->changeAssignments($multiEpisode, [$secondEmployee->id], $hr);
        $service->changeAssignments($multiEpisode, [$employee->id], $hr);
        $episodeMetrics = $this->analytics()->weekly($hr, 'ARTSCI', date: '2026-12-08')['tasks'];
        $this->assertSame(6, $episodeMetrics['assignment_episodes_created']);
        $this->assertSame(4, $episodeMetrics['unique_tasks_with_new_episodes']);
        $this->assertSame(2, $episodeMetrics['unique_employees_assigned']);
        $this->assertSame(3, $episodeMetrics['assignment_history_event_counts']['assignment_ended']);

        $cancelled = $service->createTask($hr, [
            'title' => 'Cancelled in period', 'description' => 'Cancelled', 'priority' => 'low', 'due_at' => null,
        ], [$employee->id]);
        $service->cancelTask($cancelled, $hr);
        $cancelMetrics = $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-08')['tasks'];
        $this->assertSame(3, $cancelMetrics['cancelled_assignment_episodes']);
    }

    public function test_company_department_and_employee_scopes_are_enforced_and_hr_cannot_combine(): void
    {
        $hr = $this->user();
        $superAdmin = $this->user('super_admin');
        $artsciDepartment = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Research']);
        $afcDepartment = HrDepartment::create(['company' => 'AFC', 'name' => 'Operations']);
        $artsci = $this->employee('ARTSCI', 'ARTSCI', ['department_id' => $artsciDepartment->id]);
        $afc = $this->employee('AFC', 'AFC', ['department_id' => $afcDepartment->id]);

        $this->assertSame(1, $this->analytics()->weekly($hr, 'ARTSCI')['scope']['employee_count']);
        $this->assertSame(1, $this->analytics()->weekly($hr, 'AFC')['scope']['employee_count']);
        $this->assertSame(2, $this->analytics()->weekly($superAdmin, null)['scope']['employee_count']);
        $this->assertSame(1, $this->analytics()->weekly($hr, 'ARTSCI', departmentId: $artsciDepartment->id)['scope']['employee_count']);

        try {
            $this->analytics()->weekly($hr, null);
            $this->fail('HR must not receive a combined-company report.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        try {
            $this->analytics()->weekly($hr, 'ARTSCI', employeeId: $afc->id);
            $this->fail('An employee from another company must not be queryable.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
        try {
            $this->analytics()->weekly($this->user('admin'), 'ARTSCI');
            $this->fail('General admin access must not grant HR analytics permissions.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_empty_scope_returns_zero_metrics_and_safe_trends(): void
    {
        $hr = $this->user();
        $result = $this->analytics()->weekly($hr, 'ARTSCI', date: '2026-12-09');

        $this->assertSame(0, $result['scope']['employee_count']);
        $this->assertSame(0, $result['daily_reporting']['eligible_employee_days']);
        $this->assertSame(0.0, $result['attendance']['punctuality_percentage']);
        $this->assertCount(7, $result['attendance']['trend']);
        $this->assertSame(0, $result['tasks']['current_outstanding_assignments']);

        $employee = $this->employee('NO-RECORDS');
        $individual = $this->analytics()->monthly($hr, 'ARTSCI', employeeId: $employee->id, date: '2026-12-09');
        $this->assertSame(1, $individual['scope']['employee_count']);
        $this->assertSame(0, $individual['daily_reporting']['reports_submitted']);
        $this->assertSame(0, $individual['performance']['evaluation_count']);
        $this->assertSame([], $individual['tasks']['employee_history']);
    }
}
