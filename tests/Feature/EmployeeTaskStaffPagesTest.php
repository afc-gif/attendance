<?php

namespace Tests\Feature;

use App\Models\AttendanceCredential;
use App\Models\Employee;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskAssignment;
use App\Models\User;
use App\Services\EmployeeTaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeTaskStaffPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32))]);
    }

    private function user(string $role = 'artsci_staff'): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'approved']);
    }

    private function employee(User $user, string $suffix): Employee
    {
        return Employee::create([
            'user_id' => $user->id,
            'employee_id' => 'STAFF-TASK-'.$suffix,
            'company' => 'ARTSCI',
            'first_name' => 'Task',
            'last_name' => 'Staff '.$suffix,
            'employment_status' => 'active',
            'employment_type' => 'full_time',
            'confirmation_status' => 'confirmed',
        ]);
    }

    private function task(User $creator, Employee ...$employees): EmployeeTask
    {
        return app(EmployeeTaskService::class)->createTask($creator, [
            'title' => 'Staff task',
            'description' => 'Complete the assigned work.',
            'priority' => 'high',
            'due_at' => now()->addDay(),
        ], collect($employees)->pluck('id')->all());
    }

    private function signInStaff(User $user): void
    {
        $credential = AttendanceCredential::create([
            'user_id' => $user->id,
            'credential_id' => 'employee-task-page-'.$user->id,
            'public_key' => 'test-public-key',
            'attestation_format' => 'webauthn',
            'sign_count' => 0,
            'is_active' => true,
            'approval_status' => 'approved',
            'registered_at' => now(),
        ]);

        $this->actingAs($user)->withSession(['staff_passkey_credential_id' => $credential->id]);
    }

    public function test_staff_can_view_only_their_tasks_and_cannot_access_another_assignment_by_url(): void
    {
        $admin = $this->user('admin');
        $firstUser = $this->user();
        $secondUser = $this->user();
        $firstEmployee = $this->employee($firstUser, 'A');
        $secondEmployee = $this->employee($secondUser, 'B');
        $mineTask = $this->task($admin, $firstEmployee);
        $mineTask->update(['title' => 'My private assignment']);
        $otherTask = $this->task($admin, $secondEmployee);
        $otherTask->update(['title' => 'Other private assignment']);
        $mine = $mineTask->assignments->firstOrFail();
        $theirs = $otherTask->assignments->firstOrFail();

        $this->signInStaff($firstUser);
        $this->get(route('staff.my-tasks.index', ['employee_id' => $secondEmployee->id]))
            ->assertOk()->assertSee('My private assignment')->assertDontSee('Other private assignment');
        $this->get(route('staff.my-tasks.show', $mine->id))->assertOk()->assertSee('Complete the assigned work.');
        $this->get(route('staff.my-tasks.show', $theirs->id))->assertNotFound();
        $this->post(route('staff.my-tasks.acknowledge', $theirs->id))->assertNotFound();
        $this->assertSame('pending', $theirs->fresh()->status);
    }

    public function test_staff_can_acknowledge_start_submit_progress_request_help_and_complete(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user();
        $employee = $this->employee($staff, 'ACTIONS');
        $task = $this->task($admin, $employee);
        $assignment = $task->assignments->firstOrFail();
        $this->signInStaff($staff);

        $this->post(route('staff.my-tasks.acknowledge', $assignment->id), [
            'title' => 'Forged title', 'description' => 'Forged description', 'priority' => 'urgent',
            'created_by' => $staff->id, 'employee_ids' => [],
        ])->assertRedirect(route('staff.my-tasks.show', $assignment->id));
        $this->assertSame('acknowledged', $assignment->fresh()->status);
        $this->assertSame('Staff task', $task->fresh()->title);
        $this->assertSame('high', $task->fresh()->priority);
        $this->assertSame($admin->id, $task->fresh()->created_by);
        $this->assertSame($employee->id, $assignment->fresh()->employee_id);

        $this->post(route('staff.my-tasks.start', $assignment->id))->assertRedirect();
        $this->assertSame('in_progress', $assignment->fresh()->status);
        $this->post(route('staff.my-tasks.updates.store', $assignment->id), [
            'type' => 'progress', 'body' => 'First progress update.',
        ])->assertRedirect();
        $this->post(route('staff.my-tasks.updates.store', $assignment->id), [
            'type' => 'assistance', 'body' => 'Please provide access to the project folder.',
        ])->assertRedirect();
        $this->post(route('staff.my-tasks.complete', $assignment->id), [
            'completion_notes' => 'Completed and reviewed the assigned work.',
        ])->assertRedirect();

        $this->assertSame('completed', $assignment->fresh()->status);
        $this->assertDatabaseHas('employee_task_updates', ['employee_task_assignment_id' => $assignment->id, 'type' => 'progress', 'body' => 'First progress update.']);
        $this->assertDatabaseHas('employee_task_updates', ['employee_task_assignment_id' => $assignment->id, 'type' => 'assistance', 'body' => 'Please provide access to the project folder.']);
        $this->assertDatabaseHas('employee_task_updates', ['employee_task_assignment_id' => $assignment->id, 'type' => 'completion', 'body' => 'Completed and reviewed the assigned work.']);
        $this->assertSame(6, $assignment->histories()->count());

        $detail = $this->get(route('staff.my-tasks.show', $assignment->id))->assertOk();
        $detail->assertSee('Completed and reviewed the assigned work.')
            ->assertSee('First progress update.')
            ->assertSee('Please provide access to the project folder.')
            ->assertSee('Completed');
        $this->assertStringNotContainsString('name="title"', $detail->getContent());
        $this->assertStringNotContainsString('name="employee_ids', $detail->getContent());
    }

    public function test_invalid_transitions_are_rejected_and_do_not_change_assignment(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user();
        $employee = $this->employee($staff, 'INVALID');
        $assignment = $this->task($admin, $employee)->assignments->firstOrFail();
        $this->signInStaff($staff);

        $this->from(route('staff.my-tasks.show', $assignment->id))
            ->post(route('staff.my-tasks.start', $assignment->id))
            ->assertRedirect(route('staff.my-tasks.show', $assignment->id))
            ->assertSessionHasErrors('status');
        $this->from(route('staff.my-tasks.show', $assignment->id))
            ->post(route('staff.my-tasks.complete', $assignment->id), ['completion_notes' => 'Too soon'])
            ->assertRedirect(route('staff.my-tasks.show', $assignment->id))
            ->assertSessionHasErrors('status');
        $this->assertSame('pending', $assignment->fresh()->status);
        $this->assertSame(1, $assignment->histories()->count());
    }

    public function test_task_assignment_history_and_previous_updates_remain_visible_after_reassignment(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user();
        $employee = $this->employee($staff, 'HISTORY');
        $replacement = $this->employee($this->user(), 'REPLACEMENT');
        $task = $this->task($admin, $employee);
        $assignment = $task->assignments->firstOrFail();
        $service = app(EmployeeTaskService::class);
        $service->transition($assignment, 'acknowledged', $staff);
        $service->transition($assignment, 'in_progress', $staff);
        $service->addProgressUpdate($assignment, $staff, 'Saved before reassignment.');
        $service->changeAssignments($task, [$replacement->id], $admin);

        $this->signInStaff($staff);
        $detail = $this->get(route('staff.my-tasks.show', $assignment->id))->assertOk();
        $detail->assertSee('Your assignment history')
            ->assertSee('Saved before reassignment.')
            ->assertSee('episode ended')
            ->assertSee('status changed');
        $this->assertNotNull($assignment->fresh()->ended_at);
        $this->assertDatabaseHas('employee_task_histories', [
            'employee_task_assignment_id' => $assignment->id,
            'action' => 'assignment_ended',
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_staff_pages_require_authentication_and_staff_passkey_session(): void
    {
        $this->get(route('staff.my-tasks.index'))->assertRedirect(route('login'));
        $staff = $this->user();
        $this->actingAs($staff)->get(route('staff.my-tasks.index'))->assertRedirect(route('login'));
    }
}
