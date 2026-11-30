<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceCredential;
use App\Models\AttendanceSetting;
use App\Models\DailyReport;
use App\Models\DailyReportException;
use App\Models\DailyReportExceptionHistory;
use App\Models\DailyReportReview;
use App\Models\Employee;
use App\Models\HrSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function signInStaffWithPasskey(User $user): void
    {
        $credential = AttendanceCredential::create([
            'user_id' => $user->id,
            'credential_id' => 'daily-report-test-'.$user->id,
            'public_key' => 'test-public-key',
            'attestation_format' => 'webauthn',
            'sign_count' => 0,
            'is_active' => true,
            'approval_status' => 'approved',
            'registered_at' => now(),
        ]);

        $this->actingAs($user)->withSession([
            'staff_passkey_credential_id' => $credential->id,
        ]);
    }

    protected function employeeFor(User $user, bool $required = true): Employee
    {
        return Employee::create([
            'user_id' => $user->id,
            'employee_id' => 'EMP-'.$user->id,
            'company' => 'ARTSCI',
            'first_name' => 'Daily',
            'last_name' => 'Reporter',
            'employment_status' => 'active',
            'employment_type' => 'full_time',
            'confirmation_status' => 'confirmed',
            'daily_reporting_required' => $required,
        ]);
    }

    public function test_reporting_requirement_defaults_to_false(): void
    {
        $employee = Employee::create([
            'employee_id' => 'EMP-DEFAULT',
            'company' => 'ARTSCI',
            'first_name' => 'Default',
            'last_name' => 'Employee',
            'employment_status' => 'active',
            'employment_type' => 'full_time',
            'confirmation_status' => 'confirmed',
        ]);

        $this->assertFalse((bool) $employee->fresh()->daily_reporting_required);
    }

    public function test_hr_can_view_and_save_the_persistent_reporting_deadline(): void
    {
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $this->assertNull(HrSetting::getValue('daily_report_submission_deadline'));

        $this->actingAs($hr)
            ->get(route('admin.hr.settings.index'))
            ->assertOk()
            ->assertSee('Daily Reporting Submission Deadline')
            ->assertSee('value="18:00"', false);

        $this->actingAs($hr)
            ->put(route('admin.hr.settings.update'), [
                'probation_default_days' => 90,
                'hr_contact_email' => '',
                'daily_report_deadline' => '17:15',
            ])
            ->assertRedirect();

        $this->assertSame('17:15', HrSetting::getValue('daily_report_submission_deadline'));
        $this->actingAs($hr)
            ->get(route('admin.hr.settings.index'))
            ->assertSee('value="17:15"', false);

        /** @var User $superAdmin */
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'status' => 'approved']);
        $this->actingAs($superAdmin)
            ->put(route('admin.hr.settings.update'), [
                'probation_default_days' => 90,
                'hr_contact_email' => '',
                'daily_report_deadline' => '17:00',
            ])
            ->assertRedirect();
        $this->assertSame('17:00', HrSetting::getValue('daily_report_submission_deadline'));
    }

    public function test_staff_cannot_change_deadline_and_invalid_times_are_rejected(): void
    {
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        $payload = [
            'probation_default_days' => 90,
            'hr_contact_email' => '',
            'daily_report_deadline' => '25:00',
        ];

        $this->actingAs($staff)
            ->put(route('admin.hr.settings.update'), $payload)
            ->assertForbidden();

        $this->actingAs($hr)
            ->put(route('admin.hr.settings.update'), $payload)
            ->assertSessionHasErrors('daily_report_deadline');

        $this->assertNull(HrSetting::getValue('daily_report_submission_deadline'));
    }

    public function test_staff_cannot_view_another_employee_report_route(): void
    {
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        /** @var User $other */
        $other = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $this->employeeFor($staff);
        $otherEmployee = $this->employeeFor($other);
        DailyReport::create([
            'employee_id' => $otherEmployee->id,
            'user_id' => $other->id,
            'report_date' => now()->toDateString(),
            'work_completed' => 'Private report details',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->signInStaffWithPasskey($staff);
        $this->get(route('staff.daily-reports.index'))
            ->assertOk()
            ->assertDontSee('Private report details');

        $this->assertDatabaseCount('daily_reports', 1);
    }

    public function test_daily_report_routes_require_approved_passkey_and_active_staff_account(): void
    {
        foreach (['revoked_credential', 'inactive_employee', 'unapproved_account'] as $case) {
            /** @var User $staff */
            $staff = User::factory()->create([
                'role' => 'artsci_staff',
                'status' => $case === 'unapproved_account' ? 'pending' : 'approved',
            ]);
            $employee = $this->employeeFor($staff);
            if ($case === 'inactive_employee') {
                $employee->update(['employment_status' => 'inactive']);
            }

            $credential = AttendanceCredential::create([
                'user_id' => $staff->id,
                'credential_id' => 'daily-report-'.$case.'-'.$staff->id,
                'public_key' => 'test-public-key',
                'attestation_format' => 'webauthn',
                'sign_count' => 0,
                'is_active' => $case !== 'revoked_credential',
                'approval_status' => 'approved',
                'registered_at' => now(),
            ]);

            foreach (['index', 'store'] as $endpoint) {
                $this->actingAs($staff)->withSession([
                    'staff_passkey_credential_id' => $credential->id,
                ]);
                $response = $endpoint === 'index'
                    ? $this->get(route('staff.daily-reports.index'))
                    : $this->post(route('staff.daily-reports.store'), [
                        'report_date' => now()->toDateString(),
                        'work_completed' => 'Should not be accepted',
                    ]);

                $response->assertRedirect(route('login'));
            }
        }

        $this->assertDatabaseCount('daily_reports', 0);
    }

    public function test_submission_requires_check_in_and_one_report_per_date(): void
    {
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);
        /** @var User $other */
        $other = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $otherEmployee = $this->employeeFor($other);

        $this->signInStaffWithPasskey($staff);
        $this->post(route('staff.daily-reports.store'), [
                'report_date' => now()->toDateString(),
                'work_completed' => 'Completed work',
            ])
            ->assertStatus(422);

        AttendanceRecord::create([
            'user_id' => $staff->id,
            'attendance_date' => now()->toDateString(),
            'check_in_at' => now(),
            'status' => 'present',
        ]);
        $this->assertTrue(AttendanceRecord::where('user_id', $staff->id)
            ->whereDate('attendance_date', now()->toDateString())
            ->exists());

        $this->post(route('staff.daily-reports.store'), [
            'report_date' => now()->toDateString(),
            'employee_id' => $otherEmployee->id,
            'work_completed' => 'First submission',
        ])->assertRedirect(route('staff.daily-reports.index'));
        $originalReport = DailyReport::where('employee_id', $employee->id)
            ->whereDate('report_date', now()->toDateString())
            ->firstOrFail();
        $submittedAt = $originalReport->submitted_at->toDateTimeString();
        $submittedLate = $originalReport->submitted_late;

        $this->post(route('staff.daily-reports.store'), [
            'report_date' => now()->toDateString(),
            'work_completed' => 'Updated submission',
        ])->assertRedirect(route('staff.daily-reports.index'));

        $this->assertDatabaseCount('daily_reports', 1);
        $this->assertSame(
            'Updated submission',
            DailyReport::where('employee_id', $employee->id)
                ->whereDate('report_date', now()->toDateString())
                ->firstOrFail()
                ->work_completed
        );
        $this->assertSame(
            $submittedAt,
            DailyReport::where('employee_id', $employee->id)
                ->whereDate('report_date', now()->toDateString())
                ->firstOrFail()
                ->submitted_at
                ->toDateTimeString()
        );
        $this->assertSame(
            $submittedLate,
            DailyReport::where('employee_id', $employee->id)
                ->whereDate('report_date', now()->toDateString())
                ->firstOrFail()
                ->submitted_late
        );
    }

    public function test_late_report_for_yesterday_is_separate_from_today(): void
    {
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);
        $yesterday = now()->subDay()->toDateString();

        AttendanceRecord::create([
            'user_id' => $staff->id,
            'attendance_date' => $yesterday,
            'check_in_at' => now()->subDay(),
            'status' => 'present',
        ]);
        AttendanceRecord::create([
            'user_id' => $staff->id,
            'attendance_date' => now()->toDateString(),
            'check_in_at' => now(),
            'status' => 'present',
        ]);

        $this->signInStaffWithPasskey($staff);
        $this->post(route('staff.daily-reports.store'), [
            'report_date' => $yesterday,
            'work_completed' => 'Late report',
        ])->assertRedirect();
        $this->post(route('staff.daily-reports.store'), [
            'report_date' => now()->toDateString(),
            'work_completed' => 'Today report',
        ])->assertRedirect();

        $this->assertDatabaseCount('daily_reports', 2);
        $this->assertTrue(DailyReport::where('employee_id', $employee->id)
            ->whereDate('report_date', $yesterday)
            ->firstOrFail()
            ->submitted_late);
    }

    public function test_submission_lateness_uses_saved_deadline_in_application_timezone(): void
    {
        config(['app.timezone' => 'Africa/Lagos']);
        HrSetting::setValue('daily_report_submission_deadline', '17:00');
        $reportDate = CarbonImmutable::now('Africa/Lagos')->toDateString();

        /** @var User $onTimeStaff */
        $onTimeStaff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $onTimeEmployee = $this->employeeFor($onTimeStaff);
        $this->signInStaffWithPasskey($onTimeStaff);
        $this->travelTo(CarbonImmutable::parse($reportDate.' 16:59:00', 'Africa/Lagos'));
        AttendanceRecord::create([
            'user_id' => $onTimeStaff->id,
            'attendance_date' => $reportDate,
            'check_in_at' => now(),
            'status' => 'present',
        ]);
        $this->post(route('staff.daily-reports.store'), [
            'report_date' => $reportDate,
            'work_completed' => 'Submitted before the configured deadline',
        ])->assertRedirect();
        $this->assertFalse(DailyReport::where('employee_id', $onTimeEmployee->id)->firstOrFail()->submitted_late);

        /** @var User $lateStaff */
        $lateStaff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $lateEmployee = $this->employeeFor($lateStaff);
        $this->signInStaffWithPasskey($lateStaff);
        $this->travelTo(CarbonImmutable::parse($reportDate.' 17:01:00', 'Africa/Lagos'));
        AttendanceRecord::create([
            'user_id' => $lateStaff->id,
            'attendance_date' => $reportDate,
            'check_in_at' => now(),
            'status' => 'present',
        ]);
        $this->post(route('staff.daily-reports.store'), [
            'report_date' => $reportDate,
            'work_completed' => 'Submitted after the configured deadline',
        ])->assertRedirect();
        $this->assertTrue(DailyReport::where('employee_id', $lateEmployee->id)->firstOrFail()->submitted_late);

        $this->travelBack();
    }

    public function test_global_nonworking_days_are_not_overdue_or_shown_as_missed(): void
    {
        config(['app.timezone' => 'UTC']);
        $reportDate = CarbonImmutable::now('UTC')->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
        $this->travelTo(CarbonImmutable::parse($reportDate.' 19:00', 'UTC')->addDay());
        AttendanceSetting::set('working_days', ['Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']);
        HrSetting::setValue('daily_report_submission_deadline', '17:00');

        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);
        $staff->getOrCreateStaffProfile()->update(['off_days' => []]);
        AttendanceRecord::create([
            'user_id' => $staff->id,
            'attendance_date' => $reportDate,
            'check_in_at' => CarbonImmutable::parse($reportDate.' 09:00', 'UTC'),
            'status' => 'present',
        ]);
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);

        $this->actingAs($hr)
            ->get(route('admin.hr.daily-reports.index', ['date' => $reportDate]))
            ->assertOk()
            ->assertSee($employee->employee_id)
            ->assertSee('Not yet due')
            ->assertDontSee('Pending — late overdue');

        $this->signInStaffWithPasskey($staff);
        $this->get(route('staff.daily-reports.index'))
            ->assertOk()
            ->assertDontSee('Missed reports with a check-in');

        $this->travelBack();
    }

    public function test_employee_without_requirement_is_not_reportable(): void
    {
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $this->employeeFor($staff, false);

        $this->signInStaffWithPasskey($staff);
        $this->post(route('staff.daily-reports.store'), [
                'report_date' => now()->toDateString(),
                'work_completed' => 'Should not be accepted',
            ])
            ->assertForbidden();
    }

    public function test_hr_review_and_return_preserves_history(): void
    {
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);
        $report = DailyReport::create([
            'employee_id' => $employee->id,
            'user_id' => $staff->id,
            'report_date' => now()->toDateString(),
            'work_completed' => 'Work',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->actingAs($hr)->post(route('admin.hr.daily-reports.review', $report), [
            'decision' => 'returned',
            'comments' => 'Please add progress details.',
        ])->assertRedirect();

        $this->actingAs($hr)->post(route('admin.hr.daily-reports.review', $report), [
            'decision' => 'approved',
            'comments' => 'Corrected and complete.',
        ])->assertRedirect();

        $this->assertDatabaseCount('daily_report_reviews', 2);
        $this->assertSame('approved', $report->fresh()->status);
    }

    public function test_admin_cannot_access_hr_routes_but_hr_can(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);

        $this->actingAs($admin)
            ->get(route('admin.hr.daily-reports.index'))
            ->assertForbidden();

        $this->actingAs($hr)
            ->get(route('admin.hr.daily-reports.index'))
            ->assertOk();
    }

    public function test_hr_register_excludes_unrequired_staff_and_does_not_overdue_absent_or_off_day_staff(): void
    {
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        /** @var User $absent */
        $absent = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $absentEmployee = $this->employeeFor($absent);
        $absent->getOrCreateStaffProfile()->update(['off_days' => []]);
        /** @var User $offDay */
        $offDay = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $offDayEmployee = $this->employeeFor($offDay);
        $offDay->getOrCreateStaffProfile()->update(['off_days' => [now()->dayOfWeek]]);
        AttendanceRecord::create([
            'user_id' => $offDay->id,
            'attendance_date' => now()->toDateString(),
            'check_in_at' => now(),
            'status' => 'present',
        ]);
        /** @var User $notRequired */
        $notRequired = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $notRequiredEmployee = $this->employeeFor($notRequired, false);

        $this->actingAs($hr)
            ->get(route('admin.hr.daily-reports.index', ['date' => now()->toDateString()]))
            ->assertOk()
            ->assertSee($absentEmployee->employee_id)
            ->assertSee($offDayEmployee->employee_id)
            ->assertSee('Not yet due')
            ->assertDontSee($notRequiredEmployee->employee_id);
    }

    public function test_changing_deadline_preserves_submitted_lateness_but_updates_future_and_overdue_statuses(): void
    {
        config(['app.timezone' => 'UTC']);
        $reportDate = CarbonImmutable::now('UTC')->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
        HrSetting::setValue('daily_report_submission_deadline', '17:30');

        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        /** @var User $submittedStaff */
        $submittedStaff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $submittedEmployee = $this->employeeFor($submittedStaff);
        /** @var User $pendingStaff */
        $pendingStaff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $pendingEmployee = $this->employeeFor($pendingStaff);
        $this->travelTo(CarbonImmutable::parse($reportDate.' 17:45:00', 'UTC'));

        AttendanceRecord::create([
            'user_id' => $submittedStaff->id,
            'attendance_date' => $reportDate,
            'check_in_at' => now(),
            'status' => 'present',
        ]);
        AttendanceRecord::create([
            'user_id' => $pendingStaff->id,
            'attendance_date' => $reportDate,
            'check_in_at' => now(),
            'status' => 'present',
        ]);
        $report = DailyReport::create([
            'employee_id' => $submittedEmployee->id,
            'user_id' => $submittedStaff->id,
            'report_date' => $reportDate,
            'work_completed' => 'Previously on time',
            'status' => 'submitted',
            'submitted_late' => false,
            'submitted_at' => CarbonImmutable::parse($reportDate.' 17:15:00', 'UTC'),
        ]);
        $submittedAt = $report->submitted_at->toDateTimeString();
        $lateStaff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $lateEmployee = $this->employeeFor($lateStaff);
        $lateReport = DailyReport::create([
            'employee_id' => $lateEmployee->id,
            'user_id' => $lateStaff->id,
            'report_date' => $reportDate,
            'work_completed' => 'Submitted late under the original deadline',
            'status' => 'submitted',
            'submitted_late' => true,
            'submitted_at' => CarbonImmutable::parse($reportDate.' 17:40:00', 'UTC'),
        ]);

        $this->actingAs($hr)
            ->get(route('admin.hr.daily-reports.index', ['date' => $reportDate]))
            ->assertOk()
            ->assertSee('Submitted')
            ->assertSee('Submitted late')
            ->assertSee('Pending — late overdue')
            ->assertSee($pendingEmployee->employee_id);
        $this->actingAs($hr)
            ->get(route('admin.hr.daily-reports.show', $report))
            ->assertOk()
            ->assertSee('Submitted on time')
            ->assertDontSee('Submitted late');

        HrSetting::setValue('daily_report_submission_deadline', '18:00');
        $this->actingAs($hr)
            ->get(route('admin.hr.daily-reports.index', ['date' => $reportDate]))
            ->assertOk()
            ->assertSee('Submitted')
            ->assertSee('Submitted late')
            ->assertSee('Pending')
            ->assertDontSee('Pending — late overdue')
            ->assertSee($pendingEmployee->employee_id);
        $this->actingAs($hr)
            ->get(route('admin.hr.daily-reports.show', $report))
            ->assertOk()
            ->assertSee('Submitted on time')
            ->assertDontSee('Submitted late');
        $this->actingAs($hr)
            ->get(route('admin.hr.daily-reports.show', $lateReport))
            ->assertOk()
            ->assertSee('Submitted late');

        $this->assertSame($submittedAt, $report->fresh()->submitted_at->toDateTimeString());
        $this->assertTrue($lateReport->fresh()->submitted_late);

        /** @var User $futureStaff */
        $futureStaff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $futureEmployee = $this->employeeFor($futureStaff);
        $this->signInStaffWithPasskey($futureStaff);
        AttendanceRecord::create([
            'user_id' => $futureStaff->id,
            'attendance_date' => $reportDate,
            'check_in_at' => now(),
            'status' => 'present',
        ]);
        $this->post(route('staff.daily-reports.store'), [
            'report_date' => $reportDate,
            'work_completed' => 'Submitted before the changed deadline',
        ])->assertRedirect();
        $this->assertFalse(DailyReport::where('employee_id', $futureEmployee->id)->firstOrFail()->submitted_late);

        $this->travelBack();
    }

    public function test_exception_history_migration_backfills_existing_effective_exceptions(): void
    {
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);
        $exception = DailyReportException::create([
            'employee_id' => $employee->id,
            'exception_date' => '2026-11-28',
            'exception_type' => 'approved_leave',
            'reason' => 'Legacy approved leave',
            'recorded_by' => $hr->id,
        ]);

        $migration = require database_path('migrations/2026_11_30_000004_create_daily_report_exception_histories.php');
        $migration->down();
        $migration->up();

        $history = DailyReportExceptionHistory::where('daily_report_exception_id', $exception->id)->firstOrFail();
        $this->assertSame('legacy_backfilled_created', $history->action);
        $this->assertSame($employee->id, $history->employee_id);
        $this->assertSame('2026-11-28', $history->exception_date->toDateString());
        $this->assertNull($history->previous_exception_type);
        $this->assertSame('approved_leave', $history->new_exception_type);
        $this->assertSame('Legacy approved leave', $history->new_reason);
        $this->assertSame($hr->id, $history->actor_user_id);
        $this->assertSame($hr->name, $history->actor_name);
        $this->assertDatabaseCount('daily_report_exceptions', 1);
        $this->assertSame('Legacy approved leave', $exception->fresh()->reason);
    }

    public function test_staff_can_edit_returned_reports_but_not_approved_or_closed_reports(): void
    {
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        foreach ([$today, $yesterday] as $date) {
            AttendanceRecord::create([
                'user_id' => $staff->id,
                'attendance_date' => $date,
                'check_in_at' => now(),
                'status' => 'present',
            ]);
        }

        $approved = DailyReport::create([
            'employee_id' => $employee->id,
            'user_id' => $staff->id,
            'report_date' => $today,
            'work_completed' => 'Approved content',
            'status' => 'approved',
            'submitted_late' => false,
            'submitted_at' => now()->subHour(),
        ]);
        DailyReportReview::create([
            'daily_report_id' => $approved->id,
            'reviewer_user_id' => $hr->id,
            'decision' => 'approved',
            'comments' => 'Approved as submitted',
            'reviewed_at' => now(),
        ]);
        $closed = DailyReport::create([
            'employee_id' => $employee->id,
            'user_id' => $staff->id,
            'report_date' => $yesterday,
            'work_completed' => 'Closed content',
            'status' => 'closed',
            'submitted_late' => true,
            'submitted_at' => now()->subDay(),
        ]);

        $returned = DailyReport::create([
            'employee_id' => $employee->id,
            'user_id' => $staff->id,
            'report_date' => now()->subDays(2)->toDateString(),
            'work_completed' => 'Returned content',
            'status' => 'submitted',
            'submitted_late' => true,
            'submitted_at' => now()->subDays(2),
        ]);
        $returnedDate = $returned->report_date->toDateString();
        $returnedSubmittedAt = $returned->submitted_at->toDateTimeString();
        AttendanceRecord::create([
            'user_id' => $staff->id,
            'attendance_date' => $returnedDate,
            'check_in_at' => now()->subDays(2),
            'status' => 'present',
        ]);
        $this->actingAs($hr)->post(route('admin.hr.daily-reports.review', $returned), [
            'decision' => 'returned',
            'comments' => 'Please add details.',
        ])->assertRedirect();

        $originalSubmittedAt = $approved->submitted_at->toDateTimeString();
        $this->signInStaffWithPasskey($staff);
        $this->post(route('staff.daily-reports.store'), [
            'report_date' => $today,
            'work_completed' => 'Attempt to modify approved content',
        ])->assertForbidden();
        $this->post(route('staff.daily-reports.store'), [
            'report_date' => $yesterday,
            'work_completed' => 'Attempt to modify closed content',
        ])->assertForbidden();
        $this->post(route('staff.daily-reports.store'), [
            'report_date' => $returnedDate,
            'work_completed' => 'Corrected content',
        ])->assertRedirect();

        $this->assertSame('Approved content', $approved->fresh()->work_completed);
        $this->assertSame($originalSubmittedAt, $approved->fresh()->submitted_at->toDateTimeString());
        $this->assertDatabaseCount('daily_report_reviews', 2);
        $this->assertSame('Closed content', $closed->fresh()->work_completed);
        $this->assertSame('submitted', $returned->fresh()->status);
        $this->assertSame('Corrected content', $returned->fresh()->work_completed);
        $this->assertTrue($returned->fresh()->submitted_late);
        $this->assertSame($returnedSubmittedAt, $returned->fresh()->submitted_at->toDateTimeString());
        $this->assertSame(1, $returned->fresh()->reviews()->count());
        $this->assertSame('Please add details.', $returned->fresh()->reviews()->first()->comments);
    }

    public function test_first_hr_exception_creation_writes_effective_state_and_audit_history(): void
    {
        /** @var User $hr */
        $hr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);
        $date = now()->toDateString();

        $this->actingAs($hr)
            ->post(route('admin.hr.daily-reports.excuse'), [
                'employee_id' => $employee->id,
                'exception_date' => $date,
                'exception_type' => 'approved_leave',
                'reason' => 'Approved annual leave',
            ])
            ->assertRedirect();

        $exception = DailyReportException::where('employee_id', $employee->id)
            ->whereDate('exception_date', $date)
            ->firstOrFail();
        $history = DailyReportExceptionHistory::where('daily_report_exception_id', $exception->id)->firstOrFail();

        $this->assertSame('approved_leave', $exception->exception_type);
        $this->assertSame('Approved annual leave', $exception->reason);
        $this->assertSame('created', $history->action);
        $this->assertNull($history->previous_exception_type);
        $this->assertNull($history->previous_reason);
        $this->assertSame('approved_leave', $history->new_exception_type);
        $this->assertSame('Approved annual leave', $history->new_reason);
        $this->assertSame($hr->id, $history->actor_user_id);
        $this->assertSame($hr->name, $history->actor_name);
        $this->assertNotNull($history->recorded_at);
        $this->assertNotNull($history->recorded_at);

        $this->actingAs($hr)
            ->get(route('admin.hr.daily-reports.index', ['date' => $date]))
            ->assertOk()
            ->assertSee('Exception history (1)')
            ->assertSee('Approved annual leave')
            ->assertSee($hr->name);
    }

    public function test_each_change_updates_effective_exception_and_preserves_audit_history(): void
    {
        /** @var User $firstHr */
        $firstHr = User::factory()->create(['role' => 'hr', 'status' => 'approved']);
        /** @var User $secondHr */
        $secondHr = User::factory()->create(['role' => 'super_admin', 'status' => 'approved']);
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);
        $date = now()->toDateString();
        $endpoint = route('admin.hr.daily-reports.excuse');

        $this->actingAs($firstHr)->post($endpoint, [
            'employee_id' => $employee->id,
            'exception_date' => $date,
            'exception_type' => 'approved_leave',
            'reason' => 'Original leave approval',
        ])->assertRedirect();

        $this->actingAs($secondHr)->post($endpoint, [
            'employee_id' => $employee->id,
            'exception_date' => $date,
            'exception_type' => 'authorized_exception',
            'reason' => 'Changed after HR review',
        ])->assertRedirect();

        $this->actingAs($firstHr)->post($endpoint, [
            'employee_id' => $employee->id,
            'exception_date' => $date,
            'exception_type' => 'closed',
            'reason' => 'Final reporting closure',
        ])->assertRedirect();

        $exception = DailyReportException::where('employee_id', $employee->id)
            ->whereDate('exception_date', $date)
            ->firstOrFail();
        $history = DailyReportExceptionHistory::where('daily_report_exception_id', $exception->id)
            ->orderBy('id')
            ->get();

        $this->assertSame(1, DailyReportException::where('employee_id', $employee->id)->count());
        $this->assertCount(3, $history);
        $this->assertSame('closed', $exception->exception_type);
        $this->assertSame('Final reporting closure', $exception->reason);
        $this->assertSame('created', $history[0]->action);
        $this->assertSame('updated', $history[1]->action);
        $this->assertSame('approved_leave', $history[1]->previous_exception_type);
        $this->assertSame('Original leave approval', $history[1]->previous_reason);
        $this->assertSame('authorized_exception', $history[1]->new_exception_type);
        $this->assertSame('Changed after HR review', $history[1]->new_reason);
        $this->assertSame($secondHr->id, $history[1]->actor_user_id);
        $this->assertSame('authorized_exception', $history[2]->previous_exception_type);
        $this->assertSame('Changed after HR review', $history[2]->previous_reason);
        $this->assertSame('closed', $history[2]->new_exception_type);
        $this->assertSame('Final reporting closure', $history[2]->new_reason);
    }

    public function test_staff_cannot_create_or_modify_hr_exceptions(): void
    {
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);

        $this->actingAs($staff)
            ->post(route('admin.hr.daily-reports.excuse'), [
                'employee_id' => $employee->id,
                'exception_date' => now()->toDateString(),
                'exception_type' => 'closed',
                'reason' => 'Unauthorized attempt',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('daily_report_exceptions', 0);
        $this->assertDatabaseCount('daily_report_exception_histories', 0);
    }

    public function test_performance_evaluation_requires_hr_authorization(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'approved']);
        /** @var User $staff */
        $staff = User::factory()->create(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employeeFor($staff);

        $this->actingAs($admin)
            ->post(route('admin.hr.daily-reports.evaluate', $employee), [
                'evaluation_date' => now()->toDateString(),
                'communication' => 'Good',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('daily_performance_evaluations', 0);
    }
}
