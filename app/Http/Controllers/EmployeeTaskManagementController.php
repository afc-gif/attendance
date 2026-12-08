<?php

namespace App\Http\Controllers;

use App\Models\EmployeeTask;
use App\Models\EmployeeTaskAssignment;
use App\Models\EmployeeTaskHistory;
use App\Services\EmployeeTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeTaskManagementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'department_id' => ['nullable', 'integer', 'exists:hr_departments,id'],
            'status' => ['nullable', Rule::in([...\App\Models\EmployeeTaskAssignment::STATUSES, 'overdue'])],
            'priority' => ['nullable', Rule::in(EmployeeTask::PRIORITIES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $tasks = EmployeeTask::with([
            'creator', 'assignments.employee.department', 'assignments.assignedBy',
        ])
            ->when(isset($filters['employee_id']), fn ($q) => $q->whereHas('assignments', fn ($a) => $a->where('employee_id', $filters['employee_id'])))
            ->when(isset($filters['department_id']), fn ($q) => $q->whereHas('assignments.employee', fn ($e) => $e->where('department_id', $filters['department_id'])))
            ->when(isset($filters['priority']), fn ($q) => $q->where('priority', $filters['priority']))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('created_at', '<=', $filters['to']))
            ->when(isset($filters['status']) && $filters['status'] !== 'overdue', fn ($q) => $q->whereHas('assignments', fn ($a) => $a->where('status', $filters['status'])))
            ->when(($filters['status'] ?? null) === 'overdue', fn ($q) => $q->whereNotNull('due_at')->where('due_at', '<', now())->whereHas('activeAssignments', fn ($a) => $a->whereIn('status', ['pending', 'acknowledged', 'in_progress'])))
            ->latest()->paginate(25);

        $statusFilter = $filters['status'] ?? null;
        $assignmentFilters = array_intersect_key($filters, array_flip(['employee_id', 'department_id']));
        $tasks->through(fn (EmployeeTask $task) => $this->taskPayload($task, $statusFilter, false, $assignmentFilters));

        return response()->json($tasks);
    }

    public function store(Request $request, EmployeeTaskService $service): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:20000'],
            'priority' => ['required', Rule::in(EmployeeTask::PRIORITIES)],
            'due_at' => ['nullable', 'date'],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['required', 'integer', 'distinct', 'exists:employees,id'],
        ]);
        $task = $service->createTask($request->user(), $data, $data['employee_ids']);

        return response()->json($this->taskPayload($task, null, true), 201);
    }

    public function show(EmployeeTask $task): JsonResponse
    {
        $task->load([
            'creator', 'cancelledBy', 'assignments.employee.department', 'assignments.assignedBy',
            'assignments.updates.author', 'assignments.histories.actor', 'histories.actor',
        ]);

        return response()->json($this->taskPayload($task, null, true));
    }

    public function update(Request $request, EmployeeTask $task, EmployeeTaskService $service): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'required', 'string', 'max:20000'],
            'priority' => ['sometimes', 'required', Rule::in(EmployeeTask::PRIORITIES)],
            'due_at' => ['sometimes', 'nullable', 'date'],
        ]);

        return response()->json($this->taskPayload($service->updateTask($task, $request->user(), $data)));
    }

    public function assignments(Request $request, EmployeeTask $task, EmployeeTaskService $service): JsonResponse
    {
        $data = $request->validate([
            'employee_ids' => ['required', 'array'],
            'employee_ids.*' => ['required', 'integer', 'distinct', 'exists:employees,id'],
        ]);

        $updated = $service->changeAssignments($task, $data['employee_ids'], $request->user());
        $updated->load([
            'creator', 'assignments.employee.department', 'assignments.assignedBy',
            'assignments.updates.author', 'assignments.histories', 'histories.actor',
        ]);

        return response()->json($this->taskPayload($updated, null, true));
    }

    public function cancel(Request $request, EmployeeTask $task, EmployeeTaskService $service): JsonResponse
    {
        return response()->json($this->taskPayload($service->cancelTask($task, $request->user()), null, true));
    }

    /** Return only the task and employee fields that task management needs. */
    private function taskPayload(
        EmployeeTask $task,
        ?string $statusFilter = null,
        bool $detailed = false,
        array $assignmentFilters = []
    ): array
    {
        $relations = [
            'creator', 'cancelledBy', 'assignments.employee.department', 'assignments.assignedBy',
        ];
        if ($detailed) {
            $relations = [...$relations, 'assignments.updates.author', 'assignments.histories', 'histories'];
        }
        $task->loadMissing($relations);
        $episodes = $task->assignments;
        $current = $episodes->whereNull('ended_at')->values();
        $matches = $episodes->filter(fn (EmployeeTaskAssignment $assignment) =>
            $this->assignmentMatchesFilters($task, $assignment, $statusFilter, $assignmentFilters)
        );

        return [
            'id' => $task->id,
            'title' => $task->title,
            'description' => $task->description,
            'priority' => $task->priority,
            'due_at' => $task->due_at?->toISOString(),
            'created_at' => $task->created_at?->toISOString(),
            'creator' => $task->creator ? ['id' => $task->creator->id, 'name' => $task->creator->name] : null,
            'cancelled_at' => $task->cancelled_at?->toISOString(),
            'cancelled_by' => $task->cancelledBy ? ['id' => $task->cancelledBy->id, 'name' => $task->cancelledBy->name] : null,
            'current_assignments' => $current->map(fn ($assignment) => $this->assignmentPayload($assignment, $detailed))->all(),
            'assignment_history' => $episodes->map(fn ($assignment) => $this->assignmentPayload($assignment, $detailed))->all(),
            'matching_assignments' => $matches->values()->map(fn ($assignment) => $this->assignmentPayload($assignment, $detailed))->all(),
            'matching_assignment_filters' => [
                'employee_id' => isset($assignmentFilters['employee_id']) ? (int) $assignmentFilters['employee_id'] : null,
                'department_id' => isset($assignmentFilters['department_id']) ? (int) $assignmentFilters['department_id'] : null,
                'status' => $statusFilter,
            ],
            'task_history' => $detailed ? $task->histories->map(fn ($history) => $this->historyPayload($history))->all() : [],
        ];
    }

    private function assignmentMatchesFilters(
        EmployeeTask $task,
        EmployeeTaskAssignment $assignment,
        ?string $statusFilter,
        array $filters
    ): bool {
        if ($statusFilter !== null && ! $this->assignmentMatches($task, $assignment, $statusFilter)) {
            return false;
        }
        if (isset($filters['employee_id']) && (int) $assignment->employee_id !== (int) $filters['employee_id']) {
            return false;
        }
        if (isset($filters['department_id'])
            && (int) $assignment->employee?->department_id !== (int) $filters['department_id']) {
            return false;
        }

        return true;
    }

    private function assignmentMatches(EmployeeTask $task, EmployeeTaskAssignment $assignment, string $status): bool
    {
        if ($status !== 'overdue') {
            return $assignment->status === $status;
        }

        return $assignment->ended_at === null
            && in_array($assignment->status, ['pending', 'acknowledged', 'in_progress'], true)
            && $task->due_at !== null
            && $task->due_at->isBefore(now());
    }

    private function assignmentPayload(EmployeeTaskAssignment $assignment, bool $detailed): array
    {
        $employee = $assignment->employee;
        $payload = [
            'id' => $assignment->id,
            'status' => $assignment->status,
            'assigned_at' => $assignment->assigned_at?->toISOString(),
            'acknowledged_at' => $assignment->acknowledged_at?->toISOString(),
            'started_at' => $assignment->started_at?->toISOString(),
            'completed_at' => $assignment->completed_at?->toISOString(),
            'completion_notes' => $assignment->completion_notes,
            'ended_at' => $assignment->ended_at?->toISOString(),
            'assigned_by' => $assignment->assignedBy ? ['id' => $assignment->assignedBy->id, 'name' => $assignment->assignedBy->name] : null,
            'employee' => $employee ? [
                'id' => $employee->id,
                'employee_id' => $employee->employee_id,
                'name' => $employee->full_name,
                'department' => $employee->department ? ['id' => $employee->department->id, 'name' => $employee->department->name] : null,
            ] : ['id' => $assignment->employee_id, 'employee_id' => null, 'name' => null, 'department' => null],
        ];
        if ($detailed) {
            $payload['updates'] = $assignment->updates->map(fn ($update) => [
                'id' => $update->id,
                'type' => $update->type,
                'body' => $update->body,
                'created_at' => $update->created_at?->toISOString(),
                'author' => $update->author ? ['id' => $update->author->id, 'name' => $update->author->name] : null,
            ])->all();
            $payload['history'] = $assignment->histories->map(fn ($history) => $this->historyPayload($history))->all();
        }

        return $payload;
    }

    private function historyPayload(EmployeeTaskHistory $history): array
    {
        return [
            'id' => $history->id,
            'actor_name' => $history->actor_name,
            'action' => $history->action,
            'old_values' => $history->old_values,
            'new_values' => $history->new_values,
            'created_at' => $history->created_at?->toISOString(),
        ];
    }
}
