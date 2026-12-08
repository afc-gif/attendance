<?php

namespace Tests\Feature;

use App\Models\AttendanceCredential;
use App\Models\Employee;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskAssignment;
use App\Models\EmployeeTaskHistory;
use App\Models\EmployeeTaskUpdate;
use App\Models\HrDepartment;
use App\Models\User;
use App\Services\EmployeeTaskService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class EmployeeTaskManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
    }

    /** @param array<string, mixed> $attributes */
    private function createTestUser(array $attributes): User
    {
        /** @var User $user */
        $user = User::factory()->create($attributes);

        return $user;
    }

    private function employee(?User $user = null): Employee
    {
        return Employee::create([
            'user_id' => $user?->id,
            'employee_id' => 'TASK-EMP-'.uniqid(),
            'company' => 'ARTSCI',
            'first_name' => 'Task',
            'last_name' => 'Employee',
            'employment_status' => 'active',
            'employment_type' => 'full_time',
            'confirmation_status' => 'confirmed',
        ]);
    }

    private function task(User $creator, array $employees = []): EmployeeTask
    {
        return app(EmployeeTaskService::class)->createTask($creator, [
            'title' => 'Prepare report',
            'description' => 'Prepare the monthly report.',
            'priority' => 'high',
            'due_at' => now()->addDay(),
        ], collect($employees)->pluck('id')->all());
    }

    private function signInStaff(User $user): void
    {
        $credential = AttendanceCredential::create([
            'user_id' => $user->id,
            'credential_id' => 'employee-task-test-'.$user->id,
            'public_key' => 'test-public-key',
            'attestation_format' => 'webauthn',
            'sign_count' => 0,
            'is_active' => true,
            'approval_status' => 'approved',
            'registered_at' => now(),
        ]);
        $this->actingAs($user)->withSession(['staff_passkey_credential_id' => $credential->id]);
    }

    public function test_hr_and_admin_can_create_task_with_single_or_multiple_assignments(): void
    {
        $hr = $this->createTestUser(['role' => 'hr', 'status' => 'approved']);
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $first = $this->employee();
        $second = $this->employee();

        $this->actingAs($hr)->postJson(route('admin.tasks.store'), [
            'title' => 'One person', 'description' => 'Description', 'priority' => 'normal',
            'employee_ids' => [$first->id],
        ])->assertCreated()->assertJsonPath('creator.id', $hr->id);

        $response = $this->actingAs($admin)->postJson(route('admin.tasks.store'), [
            'title' => 'Team work', 'description' => 'Description', 'priority' => 'urgent',
            'employee_ids' => [$first->id, $second->id],
        ])->assertCreated();
        $this->assertCount(2, $response->json('current_assignments'));
        $this->assertDatabaseCount('employee_task_assignments', 3);
        $this->assertDatabaseHas('employee_task_histories', ['action' => 'task_created', 'actor_user_id' => $hr->id]);
    }

    public function test_duplicate_active_assignment_is_blocked_but_reassignment_preserves_old_episode(): void
    {
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $first = $this->employee();
        $second = $this->employee();
        $task = $this->task($admin, [$first]);
        $service = app(EmployeeTaskService::class);

        $service->changeAssignments($task, [$first->id], $admin);
        $this->assertSame(1, $task->assignments()->whereNull('ended_at')->count());
        try {
            EmployeeTaskAssignment::create([
                'employee_task_id' => $task->id, 'employee_id' => $first->id,
                'assigned_by' => $admin->id, 'assigned_at' => now(), 'status' => 'pending',
            ]);
            $this->fail('The database must reject a second open assignment.');
        } catch (QueryException) {
            $this->assertSame(1, $task->assignments()->whereNull('ended_at')->count());
        }

        $old = $task->assignments()->firstOrFail();
        $service->changeAssignments($task, [$second->id], $admin);
        $service->changeAssignments($task, [$first->id, $second->id], $admin);
        $this->assertNotNull($old->fresh()->ended_at);
        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertSame(2, $task->assignments()->where('employee_id', $first->id)->count());
        $this->assertDatabaseHas('employee_task_histories', ['action' => 'assignment_ended', 'employee_task_assignment_id' => $old->id]);
    }

    public function test_assignments_have_independent_status_progress_assistance_and_completion_history(): void
    {
        $admin = $this->createTestUser(['role' => 'super_admin', 'status' => 'approved']);
        $firstUser = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $secondUser = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $first = $this->employee($firstUser);
        $second = $this->employee($secondUser);
        $task = $this->task($admin, [$first, $second]);
        [$a, $b] = $task->assignments;
        $service = app(EmployeeTaskService::class);

        $service->transition($a, 'acknowledged', $firstUser);
        $service->transition($a, 'in_progress', $firstUser);
        $service->addProgressUpdate($a, $firstUser, 'Half finished');
        $service->requestAssistance($a, $firstUser, 'Need access to the finance folder');
        $service->transition($a, 'completed', $firstUser, 'Report submitted');

        $this->assertSame('completed', $a->fresh()->status);
        $this->assertSame('pending', $b->fresh()->status);
        $this->assertSame('Report submitted', $a->fresh()->completion_notes);
        $this->assertSame(['progress', 'assistance', 'completion'], $a->updates()->orderBy('id')->pluck('type')->all());
        $this->assertSame(6, $a->histories()->count());
    }

    public function test_status_transition_rules_reject_skipping_and_completion_requires_notes(): void
    {
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $staff = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $assignment = $this->task($admin, [$this->employee($staff)])->assignments->first();
        $service = app(EmployeeTaskService::class);

        try {
            $service->transition($assignment, 'in_progress', $staff);
            $this->fail('Pending assignments cannot skip acknowledgement.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame('pending', $assignment->fresh()->status);
        }
        $service->transition($assignment, 'acknowledged', $staff);
        $service->transition($assignment, 'in_progress', $staff);
        try {
            $service->transition($assignment, 'completed', $staff, ' ');
            $this->fail('Completion requires notes.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame('in_progress', $assignment->fresh()->status);
        }
    }

    public function test_overdue_is_derived_from_deadline_and_terminal_status(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $staff = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employee($staff);
        $task = app(EmployeeTaskService::class)->createTask($admin, [
            'title' => 'Due task', 'description' => 'Description', 'priority' => 'low', 'due_at' => '2026-12-08 11:59:00',
        ], [$employee->id]);
        $assignment = $task->assignments->first();
        $this->assertTrue($assignment->isOverdue());
        $assignment->update(['status' => 'completed']);
        $this->assertFalse($assignment->fresh()->isOverdue());
        $taskWithoutDeadline = app(EmployeeTaskService::class)->createTask($admin, [
            'title' => 'No deadline', 'description' => 'Description', 'priority' => 'low',
        ], [$employee->id]);
        $this->assertFalse($taskWithoutDeadline->assignments->first()->isOverdue());
        Carbon::setTestNow();
    }

    public function test_staff_routes_require_passkey_and_scope_assignment_ids_to_their_employee(): void
    {
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $firstUser = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $secondUser = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $first = $this->employee($firstUser);
        $second = $this->employee($secondUser);
        $task = $this->task($admin, [$first, $second]);
        $assignmentForOther = $task->assignments->firstWhere('employee_id', $second->id);

        $this->actingAs($firstUser)->getJson(route('staff.tasks.index'))->assertRedirect(route('login'));
        $this->signInStaff($firstUser);
        $this->getJson(route('staff.tasks.show', $assignmentForOther->id))->assertNotFound();
        $this->postJson(route('staff.tasks.start', $assignmentForOther->id))->assertNotFound();
    }

    public function test_management_routes_use_existing_admin_console_authorization(): void
    {
        $staff = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $this->actingAs($staff)->getJson(route('admin.tasks.index'))->assertForbidden();
        $this->actingAs($this->createTestUser(['role' => 'manager', 'status' => 'approved']))
            ->getJson(route('admin.tasks.index'))->assertOk();
    }

    public function test_completion_records_and_assignment_history_are_retained(): void
    {
        $admin = $this->createTestUser(['role' => 'hr', 'status' => 'approved']);
        $staff = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $assignment = $this->task($admin, [$this->employee($staff)])->assignments->first();
        $service = app(EmployeeTaskService::class);
        $service->transition($assignment, 'acknowledged', $staff);
        $service->transition($assignment, 'in_progress', $staff);
        $service->transition($assignment, 'completed', $staff, 'Done');

        $this->assertDatabaseHas('employee_task_updates', ['employee_task_assignment_id' => $assignment->id, 'type' => 'completion', 'body' => 'Done']);
        $this->assertDatabaseHas('employee_task_histories', ['employee_task_assignment_id' => $assignment->id, 'action' => 'status_changed']);
    }

    public function test_completed_assignment_can_be_reassigned_again_without_overwriting_completion(): void
    {
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $staff = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employee($staff);
        $task = $this->task($admin, [$employee]);
        $completedEpisode = $task->assignments->first();
        $service = app(EmployeeTaskService::class);
        $service->transition($completedEpisode, 'acknowledged', $staff);
        $service->transition($completedEpisode, 'in_progress', $staff);
        $service->transition($completedEpisode, 'completed', $staff, 'First completion');
        $service->changeAssignments($task, [], $admin);
        $service->changeAssignments($task, [$employee->id], $admin);

        $this->assertSame('completed', $completedEpisode->fresh()->status);
        $this->assertSame('First completion', $completedEpisode->fresh()->completion_notes);
        $this->assertNotNull($completedEpisode->fresh()->ended_at);
        $this->assertSame(2, $task->assignments()->where('employee_id', $employee->id)->count());
        $this->assertSame('pending', $task->activeAssignments()->firstOrFail()->status);
    }

    public function test_cancelling_task_closes_open_assignments_and_preserves_history(): void
    {
        $admin = $this->createTestUser(['role' => 'hr', 'status' => 'approved']);
        $first = $this->employee();
        $second = $this->employee();
        $task = $this->task($admin, [$first, $second]);

        app(EmployeeTaskService::class)->cancelTask($task, $admin);

        $this->assertNotNull($task->fresh()->cancelled_at);
        $this->assertSame(2, $task->assignments()->where('status', 'cancelled')->whereNotNull('ended_at')->count());
        $this->assertDatabaseHas('employee_task_histories', ['action' => 'task_cancelled', 'actor_user_id' => $admin->id]);
        $this->assertDatabaseCount('employee_task_assignments', 2);
    }

    public function test_management_task_responses_allowlist_employee_fields_on_all_endpoints(): void
    {
        $admin = $this->createTestUser(['role' => 'manager', 'status' => 'approved']);
        $employee = $this->employee();
        $employee->update([
            'date_of_birth' => '1990-02-03',
            'residential_address' => 'PRIVATE_ADDRESS_MARKER',
            'phone' => 'PRIVATE_PHONE_MARKER',
            'next_of_kin' => 'PRIVATE_NEXT_OF_KIN_MARKER',
        ]);

        $create = $this->actingAs($admin)->postJson(route('admin.tasks.store'), [
            'title' => 'Restricted response', 'description' => 'Task details', 'priority' => 'normal',
            'employee_ids' => [$employee->id],
        ])->assertCreated();
        $taskId = $create->json('id');
        $employeeData = $create->json('current_assignments.0.employee');
        $this->assertSame(['id', 'employee_id', 'name', 'department'], array_keys($employeeData));

        foreach ([
            route('admin.tasks.index'),
            route('admin.tasks.show', $taskId),
            route('admin.tasks.update', $taskId),
            route('admin.tasks.assignments.update', $taskId),
            route('admin.tasks.cancel', $taskId),
        ] as $url) {
            $response = match ($url) {
                route('admin.tasks.index') => $this->getJson($url),
                route('admin.tasks.show', $taskId) => $this->getJson($url),
                route('admin.tasks.update', $taskId) => $this->putJson($url, ['title' => 'Updated title']),
                route('admin.tasks.assignments.update', $taskId) => $this->putJson($url, ['employee_ids' => [$employee->id]]),
                default => $this->postJson($url),
            };
            $this->assertSame(200, $response->status());
            $this->assertStringNotContainsString('PRIVATE_ADDRESS_MARKER', $response->getContent());
            $this->assertStringNotContainsString('PRIVATE_PHONE_MARKER', $response->getContent());
            $this->assertStringNotContainsString('PRIVATE_NEXT_OF_KIN_MARKER', $response->getContent());
            $this->assertStringNotContainsString('1990-02-03', $response->getContent());
        }
    }

    public function test_management_status_filter_matches_episode_and_returns_current_and_history_separately(): void
    {
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $staff = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $employee = $this->employee($staff);
        $task = $this->task($admin, [$employee]);
        $completedEpisode = $task->assignments->first();
        $service = app(EmployeeTaskService::class);
        $service->transition($completedEpisode, 'acknowledged', $staff);
        $service->transition($completedEpisode, 'in_progress', $staff);
        $service->transition($completedEpisode, 'completed', $staff, 'Completed once');
        $service->changeAssignments($task, [] , $admin);
        $service->changeAssignments($task, [$employee->id], $admin);

        $completed = $this->actingAs($admin)->getJson(route('admin.tasks.index', ['status' => 'completed']))
            ->assertOk()->json('data.0');
        $this->assertCount(1, $completed['matching_assignments']);
        $this->assertSame('completed', $completed['matching_assignments'][0]['status']);
        $this->assertSame('pending', $completed['current_assignments'][0]['status']);
        $this->assertCount(2, $completed['assignment_history']);

        $pending = $this->actingAs($admin)->getJson(route('admin.tasks.index', ['status' => 'pending']))
            ->assertOk()->json('data.0');
        $this->assertCount(1, $pending['matching_assignments']);
        $this->assertSame('pending', $pending['matching_assignments'][0]['status']);
    }

    public function test_employee_filter_limits_matching_episodes_but_keeps_task_wide_assignments(): void
    {
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $first = $this->employee();
        $second = $this->employee();
        $task = $this->task($admin, [$first, $second]);

        $result = $this->actingAs($admin)->getJson(route('admin.tasks.index', ['employee_id' => $first->id]))
            ->assertOk()->json('data.0');

        $this->assertCount(1, $result['matching_assignments']);
        $this->assertSame($first->id, $result['matching_assignments'][0]['employee']['id']);
        $this->assertCount(2, $result['current_assignments']);
        $this->assertCount(2, $result['assignment_history']);
        $this->assertSame($first->id, $result['matching_assignment_filters']['employee_id']);
        $this->assertNull($result['matching_assignment_filters']['department_id']);
    }

    public function test_department_filter_limits_matching_episodes_to_that_department(): void
    {
        $admin = $this->createTestUser(['role' => 'manager', 'status' => 'approved']);
        $alpha = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Alpha']);
        $beta = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Beta']);
        $first = $this->employee();
        $second = $this->employee();
        $third = $this->employee();
        $first->update(['department_id' => $alpha->id]);
        $second->update(['department_id' => $alpha->id]);
        $third->update(['department_id' => $beta->id]);
        $task = $this->task($admin, [$first, $second, $third]);

        $result = $this->actingAs($admin)->getJson(route('admin.tasks.index', ['department_id' => $alpha->id]))
            ->assertOk()->json('data.0');

        $this->assertCount(2, $result['matching_assignments']);
        $this->assertSame([$first->id, $second->id], collect($result['matching_assignments'])
            ->pluck('employee.id')->sort()->values()->all());
        $this->assertCount(3, $result['current_assignments']);
        $this->assertCount(3, $result['assignment_history']);
        $this->assertSame($alpha->id, $result['matching_assignment_filters']['department_id']);
    }

    public function test_employee_department_and_status_filters_match_the_same_assignment_episode(): void
    {
        $admin = $this->createTestUser(['role' => 'hr', 'status' => 'approved']);
        $staff = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $alpha = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Alpha']);
        $beta = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Beta']);
        $employeeA = $this->employee($staff);
        $employeeB = $this->employee();
        $employeeC = $this->employee();
        $employeeA->update(['department_id' => $alpha->id]);
        $employeeB->update(['department_id' => $alpha->id]);
        $employeeC->update(['department_id' => $beta->id]);
        $task = $this->task($admin, [$employeeA, $employeeB, $employeeC]);
        $service = app(EmployeeTaskService::class);
        $episodeA = $task->assignments->firstWhere('employee_id', $employeeA->id);
        $episodeC = $task->assignments->firstWhere('employee_id', $employeeC->id);
        $service->transition($episodeA, 'acknowledged', $staff);
        $service->transition($episodeA, 'in_progress', $staff);
        $service->transition($episodeA, 'completed', $staff, 'A completed');
        $service->transition($episodeC, 'acknowledged', $admin);
        $service->transition($episodeC, 'in_progress', $admin);
        $service->transition($episodeC, 'completed', $admin, 'C completed');

        $filters = [
            'employee_id' => $employeeA->id,
            'department_id' => $alpha->id,
            'status' => 'completed',
        ];
        $result = $this->actingAs($admin)->getJson(route('admin.tasks.index', $filters))
            ->assertOk()->json('data.0');
        $this->assertCount(1, $result['matching_assignments']);
        $this->assertSame($employeeA->id, $result['matching_assignments'][0]['employee']['id']);
        $this->assertSame('completed', $result['matching_assignments'][0]['status']);
        $this->assertSame($employeeA->id, $result['matching_assignment_filters']['employee_id']);
        $this->assertSame($alpha->id, $result['matching_assignment_filters']['department_id']);
        $this->assertSame('completed', $result['matching_assignment_filters']['status']);

        // These task-level filters independently match different episodes, but no
        // single assignment satisfies employee A, department Beta and completed.
        $crossEpisodeResult = $this->getJson(route('admin.tasks.index', [
            'employee_id' => $employeeA->id,
            'department_id' => $beta->id,
            'status' => 'completed',
        ]))->assertOk()->json('data.0');
        $this->assertSame([], $crossEpisodeResult['matching_assignments']);
        $this->assertCount(3, $crossEpisodeResult['assignment_history']);
    }

    public function test_cancelled_filter_keeps_reassigned_episode_history_and_multiple_current_statuses(): void
    {
        $admin = $this->createTestUser(['role' => 'hr', 'status' => 'approved']);
        $firstUser = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $secondUser = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $first = $this->employee($firstUser);
        $second = $this->employee($secondUser);
        $task = $this->task($admin, [$first]);
        $service = app(EmployeeTaskService::class);
        $service->changeAssignments($task, [] , $admin);
        $service->changeAssignments($task, [$first->id, $second->id], $admin);
        $currentForFirst = $task->activeAssignments()->where('employee_id', $first->id)->firstOrFail();
        $service->transition($currentForFirst, 'acknowledged', $firstUser);
        $service->transition($currentForFirst, 'in_progress', $firstUser);

        $cancelled = $this->actingAs($admin)->getJson(route('admin.tasks.index', ['status' => 'cancelled']))
            ->assertOk()->json('data.0');
        $this->assertCount(1, $cancelled['matching_assignments']);
        $this->assertSame('cancelled', $cancelled['matching_assignments'][0]['status']);
        $this->assertCount(2, $cancelled['current_assignments']);
        $this->assertCount(3, $cancelled['assignment_history']);

        $pending = $this->actingAs($admin)->getJson(route('admin.tasks.index', ['status' => 'pending']))
            ->assertOk()->json('data.0');
        $this->assertCount(1, $pending['matching_assignments']);
        $this->assertSame($second->id, $pending['matching_assignments'][0]['employee']['id']);
        $this->assertSame(1, $task->currentEmployees()->whereKey($first->id)->get()->count());
        $this->assertSame(1, $task->historicalEmployees()->whereKey($first->id)->get()->count());
        $this->assertSame(2, $task->assignmentEpisodes()->where('employee_id', $first->id)->count());
    }

    public function test_task_level_cancellation_is_filterable_and_preserves_cancelled_episodes(): void
    {
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $task = $this->task($admin, [$this->employee(), $this->employee()]);
        app(EmployeeTaskService::class)->cancelTask($task, $admin);

        $cancelled = $this->actingAs($admin)->getJson(route('admin.tasks.index', ['status' => 'cancelled']))
            ->assertOk()->json('data.0');
        $this->assertCount(2, $cancelled['matching_assignments']);
        $this->assertSame([], $cancelled['current_assignments']);
        $this->assertCount(2, $cancelled['assignment_history']);
    }

    public function test_staff_responses_expose_display_names_without_user_account_fields(): void
    {
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $staff = $this->createTestUser(['role' => 'artsci_staff', 'status' => 'approved']);
        $assignment = $this->task($admin, [$this->employee($staff)])->assignments->first();
        $this->signInStaff($staff);

        $response = $this->getJson(route('staff.tasks.show', $assignment->id))->assertOk();
        $body = $response->getContent();
        $this->assertStringNotContainsString($staff->email, $body);
        $this->assertStringNotContainsString($admin->email, $body);
        $this->assertStringNotContainsString('artsci_staff', $body);
        $this->assertStringNotContainsString('approved', $body);
        $this->assertArrayHasKey('creator_name', $response->json('task'));
        $this->assertArrayNotHasKey('creator', $response->json('task'));
        $index = $this->getJson(route('staff.tasks.index'))->assertOk();
        $this->assertStringNotContainsString($staff->email, $index->getContent());
        $this->assertStringNotContainsString($admin->email, $index->getContent());

        $this->postJson(route('staff.tasks.acknowledge', $assignment->id))->assertOk();
        $this->postJson(route('staff.tasks.start', $assignment->id))->assertOk()
            ->assertJsonMissingPath('employee.date_of_birth')
            ->assertJsonMissingPath('task.creator.email');
        $update = $this->postJson(route('staff.tasks.updates.store', $assignment->id), [
            'type' => 'progress', 'body' => 'Working on it',
        ])->assertCreated();
        $this->assertStringNotContainsString($staff->email, $update->getContent());
        $this->assertStringNotContainsString($admin->email, $update->getContent());
        $this->assertArrayNotHasKey('author_user_id', $update->json());
        $completion = $this->postJson(route('staff.tasks.complete', $assignment->id), [
            'completion_notes' => 'Completed safely',
        ])->assertOk();
        $this->assertStringNotContainsString($staff->email, $completion->getContent());
        $this->assertStringNotContainsString($admin->email, $completion->getContent());
    }

    public function test_transaction_rolls_back_task_and_assignments_when_history_write_fails(): void
    {
        $admin = $this->createTestUser(['role' => 'admin', 'status' => 'approved']);
        $employee = $this->employee();
        Event::listen('eloquent.creating: '.EmployeeTaskHistory::class, function () {
            throw new \RuntimeException('Simulated history storage failure');
        });

        try {
            $this->task($admin, [$employee]);
            $this->fail('Expected transactional history failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated history storage failure', $exception->getMessage());
        }

        $this->assertDatabaseCount('employee_tasks', 0);
        $this->assertDatabaseCount('employee_task_assignments', 0);
    }
}
