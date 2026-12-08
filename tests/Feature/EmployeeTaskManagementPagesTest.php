<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskAssignment;
use App\Models\HrDepartment;
use App\Models\User;
use App\Services\EmployeeTaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EmployeeTaskManagementPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'approved']);
    }

    private function employee(string $suffix, ?User $user = null, ?HrDepartment $department = null): Employee
    {
        return Employee::create([
            'user_id' => $user?->id,
            'employee_id' => 'PAGE-'.$suffix,
            'company' => 'ARTSCI',
            'first_name' => 'Page',
            'last_name' => 'Employee '.$suffix,
            'department_id' => $department?->id,
            'employment_status' => 'active',
            'employment_type' => 'full_time',
            'confirmation_status' => 'confirmed',
        ]);
    }

    private function makeTask(User $actor, array $employees, array $attributes = []): EmployeeTask
    {
        return app(EmployeeTaskService::class)->createTask($actor, array_merge([
            'title' => 'Monthly task',
            'description' => 'Prepare the monthly report.',
            'priority' => 'normal',
            'due_at' => now()->addDay(),
        ], $attributes), collect($employees)->pluck('id')->all());
    }

    private function taskRow(string $html, int $taskId): string
    {
        $link = 'href="'.route('admin.task-management.show', $taskId).'"';
        $position = strpos($html, $link);
        $this->assertNotFalse($position, 'Expected task row link was not rendered.');
        $start = strrpos(substr($html, 0, $position), '<tr class="hover:bg-slate-50 align-top">');
        $end = strpos($html, '</tr>', $position);
        $this->assertNotFalse($start, 'Expected task table row was not rendered.');
        $this->assertNotFalse($end, 'Expected task table row end was not rendered.');

        return substr($html, $start, $end + 5 - $start);
    }

    public function test_hr_super_admin_admin_manager_and_executive_can_access_pages_but_staff_cannot(): void
    {
        foreach (['hr', 'super_admin', 'admin', 'manager', 'executive'] as $role) {
            $this->actingAs($this->user($role))->get(route('admin.task-management.index'))->assertOk();
        }

        $this->actingAs($this->user('artsci_staff'))->get(route('admin.task-management.index'))->assertForbidden();
    }

    public function test_dashboard_counts_tasks_and_assignment_statuses_and_overdue_separately(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $admin = $this->user('admin');
        $staffUser = $this->user('artsci_staff');
        $first = $this->employee('A', $staffUser);
        $second = $this->employee('B');
        $task = $this->makeTask($admin, [$first, $second], ['due_at' => '2026-12-08 11:00:00']);
        $assignment = $task->assignments->first();
        app(EmployeeTaskService::class)->transition($assignment, 'acknowledged', $staffUser);
        app(EmployeeTaskService::class)->transition($assignment, 'in_progress', $staffUser);
        app(EmployeeTaskService::class)->transition($assignment, 'completed', $staffUser, 'Finished');
        $cancelledTask = $this->makeTask($admin, [$this->employee('C')], ['title' => 'Cancelled dashboard item']);
        app(EmployeeTaskService::class)->cancelTask($cancelledTask, $admin);

        $response = $this->actingAs($admin)->get(route('admin.task-management.index'))->assertOk();
        $response->assertSee('Total tasks')->assertSee('Pending assignments')->assertSee('Acknowledged');
        $response->assertViewHas('summary', function (array $summary) {
            return $summary['tasks'] === 2
                && $summary['pending'] === 1
                && $summary['acknowledged'] === 0
                && $summary['in_progress'] === 0
                && $summary['completed'] === 1
                && $summary['overdue'] === 1
                && $summary['cancelled'] === 1;
        });
        Carbon::setTestNow();
    }

    public function test_search_filters_and_pagination_preserve_query_strings(): void
    {
        $admin = $this->user('manager');
        $department = HrDepartment::create(['company' => 'ARTSCI', 'name' => 'Research']);
        $employee = $this->employee('SEARCH', null, $department);
        $task = $this->makeTask($admin, [$employee], ['title' => 'Needle task', 'description' => 'special phrase', 'priority' => 'urgent']);
        for ($i = 0; $i < 21; $i++) {
            $this->makeTask($admin, [$employee], ['title' => 'Other task '.$i]);
        }

        $response = $this->actingAs($admin)->get(route('admin.task-management.index', [
            'search' => 'Needle', 'employee_id' => $employee->id, 'department_id' => $department->id,
            'status' => 'pending', 'priority' => 'urgent', 'from' => now()->toDateString(), 'to' => now()->toDateString(),
        ]))->assertOk();
        $response->assertSee('Needle task');
        $response->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 1 && $tasks->first()->id === $task->id);

        $paged = $this->get(route('admin.task-management.index', ['search' => 'Other task', 'page' => 2]))->assertOk();
        $paged->assertViewHas('tasks', fn ($tasks) => $tasks->currentPage() === 2 && str_contains($tasks->previousPageUrl() ?? '', 'search=Other'));
    }

    public function test_overdue_filter_uses_deadline_and_open_assignment_status(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $admin = $this->user('hr');
        $employee = $this->employee('LATE');
        $overdue = $this->makeTask($admin, [$employee], ['title' => 'Overdue item', 'due_at' => '2026-12-08 11:00:00']);
        $this->makeTask($admin, [$employee], ['title' => 'Future item', 'due_at' => '2026-12-09 11:00:00']);

        $response = $this->actingAs($admin)->get(route('admin.task-management.index', ['overdue' => 1]))->assertOk();
        $response->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 1 && $tasks->first()->id === $overdue->id);
        $this->assertFalse(array_key_exists('overdue', $overdue->getAttributes()));
        Carbon::setTestNow();
    }

    public function test_dashboard_and_task_rows_exclude_ended_workload_episodes_from_current_counts_and_overdue(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $admin = $this->user('admin');
        $employees = collect(range(1, 7))->map(fn ($number) => $this->employee('EPISODE-'.$number))->all();
        $task = $this->makeTask($admin, $employees, ['title' => 'Mixed episode task', 'due_at' => '2026-12-08 11:00:00']);
        $assignments = $task->assignments()->orderBy('id')->get();

        foreach ([0 => 'pending', 1 => 'acknowledged', 2 => 'in_progress'] as $index => $status) {
            $assignments[$index]->update(['status' => $status, 'ended_at' => now()->subHour()]);
        }
        foreach ([3 => 'pending', 4 => 'acknowledged', 5 => 'in_progress'] as $index => $status) {
            $assignments[$index]->update(['status' => $status, 'ended_at' => null]);
        }
        $assignments[6]->update(['status' => 'completed', 'ended_at' => now()->subHour(), 'completed_at' => now()->subHour()]);

        $historicalOnly = $this->makeTask($admin, [$this->employee('HISTORY-ONLY')], [
            'title' => 'Historical only task', 'due_at' => '2026-12-08 11:00:00',
        ]);
        $historicalOnly->assignments()->firstOrFail()->update(['status' => 'in_progress', 'ended_at' => now()->subHour()]);

        $cancelled = $this->makeTask($admin, [$this->employee('CANCELLED-OVERDUE')], [
            'title' => 'Cancelled overdue task', 'due_at' => '2026-12-08 11:00:00',
        ]);
        app(EmployeeTaskService::class)->cancelTask($cancelled, $admin);

        $noDeadline = $this->makeTask($admin, [$this->employee('NO-DEADLINE')], [
            'title' => 'No deadline task', 'due_at' => null,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.task-management.index'))->assertOk();
        $response->assertViewHas('summary', function (array $summary) {
            return $summary['pending'] === 2
                && $summary['acknowledged'] === 1
                && $summary['in_progress'] === 1
                && $summary['completed'] === 1
                && $summary['overdue'] === 3
                && $summary['cancelled'] === 1;
        });

        $html = $response->getContent();
        $this->assertStringContainsString('Overdue</div>', $this->taskRow($html, $task->id));
        $this->assertStringNotContainsString('Overdue</div>', $this->taskRow($html, $historicalOnly->id));
        $this->assertStringNotContainsString('Overdue</div>', $this->taskRow($html, $cancelled->id));
        $this->assertStringNotContainsString('Overdue</div>', $this->taskRow($html, $noDeadline->id));

        $this->get(route('admin.task-management.index', ['overdue' => 1]))
            ->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 1 && $tasks->first()->id === $task->id);
        Carbon::setTestNow();
    }

    public function test_create_edit_assignment_changes_cancel_and_history_use_service(): void
    {
        $admin = $this->user('super_admin');
        $first = $this->employee('EDIT1');
        $second = $this->employee('EDIT2');
        $this->actingAs($admin)->post(route('admin.task-management.store'), [
            'title' => 'Created in page', 'description' => 'Description', 'priority' => 'high', 'employee_ids' => [$first->id],
        ])->assertRedirect();
        $task = EmployeeTask::where('title', 'Created in page')->firstOrFail();
        $this->get(route('admin.task-management.edit', $task))->assertOk()->assertSee('Manage assignments');
        $this->put(route('admin.task-management.update', $task), ['title' => 'Edited page task', 'description' => 'Updated description', 'priority' => 'urgent', 'due_at' => null])->assertRedirect();
        $this->put(route('admin.task-management.assignments.update', $task), ['employee_ids' => [$second->id]])->assertRedirect();
        $this->assertSame(2, $task->assignments()->count());
        $this->assertNotNull($task->assignments()->where('employee_id', $first->id)->firstOrFail()->ended_at);

        $detail = $this->get(route('admin.task-management.show', $task))->assertOk();
        $detail->assertSee('Assignment history')->assertSee('Edited page task')->assertSee('assignment ended');
        $this->post(route('admin.task-management.cancel', $task))->assertRedirect();
        $this->assertNotNull($task->fresh()->cancelled_at);
        $this->assertDatabaseHas('employee_task_histories', ['employee_task_id' => $task->id, 'action' => 'task_cancelled']);
    }

    public function test_views_allowlist_employee_information_and_mark_unlinked_accounts(): void
    {
        $admin = $this->user('executive');
        $employee = $this->employee('PRIVATE');
        $employee->update(['residential_address' => 'PRIVATE_ADDRESS_PAGE_MARKER', 'phone' => 'PRIVATE_PHONE_PAGE_MARKER']);
        $task = $this->makeTask($admin, [$employee]);

        $create = $this->actingAs($admin)->get(route('admin.task-management.create'))->assertOk();
        $create->assertSee('No linked user account')->assertDontSee('PRIVATE_ADDRESS_PAGE_MARKER')->assertDontSee('PRIVATE_PHONE_PAGE_MARKER');
        $detail = $this->get(route('admin.task-management.show', $task))->assertOk();
        $detail->assertSee('No linked user account')->assertDontSee('PRIVATE_ADDRESS_PAGE_MARKER')->assertDontSee('PRIVATE_PHONE_PAGE_MARKER');
    }

    public function test_existing_json_management_endpoints_remain_json(): void
    {
        $admin = $this->user('admin');
        $employee = $this->employee('JSON');
        $this->actingAs($admin)->getJson(route('admin.tasks.index'))->assertOk()->assertJsonStructure(['data']);
        $this->postJson(route('admin.tasks.store'), [
            'title' => 'JSON task', 'description' => 'Still JSON', 'priority' => 'normal', 'employee_ids' => [$employee->id],
        ])->assertCreated()->assertJsonPath('title', 'JSON task');
    }
}
