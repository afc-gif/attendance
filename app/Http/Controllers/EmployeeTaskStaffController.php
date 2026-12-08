<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeTaskAssignment;
use App\Models\EmployeeTaskUpdate;
use App\Services\EmployeeTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeTaskStaffController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $employee = $this->employeeFor($request);
        $assignments = EmployeeTaskAssignment::with(['task.creator', 'assignedBy', 'updates.author', 'histories'])
            ->where('employee_id', $employee->id)->latest('assigned_at')->paginate(20);
        $assignments->through(fn (EmployeeTaskAssignment $assignment) => $this->assignmentPayload($assignment));

        return response()->json($assignments);
    }

    public function show(Request $request, int $assignment): JsonResponse
    {
        $record = $this->assignmentFor($request, $assignment);

        $record->load(['task.creator', 'assignedBy', 'updates.author', 'histories']);

        return response()->json($this->assignmentPayload($record));
    }

    public function acknowledge(Request $request, int $assignment, EmployeeTaskService $service): JsonResponse
    {
        return $this->transition($request, $assignment, 'acknowledged', $service);
    }

    public function start(Request $request, int $assignment, EmployeeTaskService $service): JsonResponse
    {
        return $this->transition($request, $assignment, 'in_progress', $service);
    }

    public function complete(Request $request, int $assignment, EmployeeTaskService $service): JsonResponse
    {
        $data = $request->validate(['completion_notes' => ['required', 'string', 'max:10000']]);
        $record = $this->assignmentFor($request, $assignment);

        $updated = $service->transition($record, 'completed', $request->user(), $data['completion_notes']);
        $updated->load(['task.creator', 'assignedBy', 'updates.author', 'histories']);

        return response()->json($this->assignmentPayload($updated));
    }

    public function update(Request $request, int $assignment, EmployeeTaskService $service): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:progress,assistance'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $record = $this->assignmentFor($request, $assignment);
        $update = $data['type'] === 'progress'
            ? $service->addProgressUpdate($record, $request->user(), $data['body'])
            : $service->requestAssistance($record, $request->user(), $data['body']);

        return response()->json([
            'id' => $update->id,
            'type' => $update->type,
            'body' => $update->body,
            'created_at' => $update->created_at?->toISOString(),
            'author_name' => $request->user()->name,
        ], 201);
    }

    private function transition(Request $request, int $assignment, string $to, EmployeeTaskService $service): JsonResponse
    {
        $updated = $service->transition($this->assignmentFor($request, $assignment), $to, $request->user());
        $updated->load(['task.creator', 'assignedBy', 'updates.author', 'histories']);

        return response()->json($this->assignmentPayload($updated));
    }

    private function assignmentFor(Request $request, int $assignmentId): EmployeeTaskAssignment
    {
        return EmployeeTaskAssignment::where('employee_id', $this->employeeFor($request)->id)
            ->findOrFail($assignmentId);
    }

    private function employeeFor(Request $request): Employee
    {
        $employee = $request->user()->hrEmployee;
        abort_if(! $employee, 403, 'No HR employee record is linked to this account.');

        return $employee;
    }

    /** Staff responses expose display names only; never serialize User models. */
    private function assignmentPayload(EmployeeTaskAssignment $assignment): array
    {
        $task = $assignment->task;

        return [
            'id' => $assignment->id,
            'status' => $assignment->status,
            'assigned_at' => $assignment->assigned_at?->toISOString(),
            'acknowledged_at' => $assignment->acknowledged_at?->toISOString(),
            'started_at' => $assignment->started_at?->toISOString(),
            'completed_at' => $assignment->completed_at?->toISOString(),
            'completion_notes' => $assignment->completion_notes,
            'ended_at' => $assignment->ended_at?->toISOString(),
            'is_overdue' => $assignment->isOverdue(),
            'assigned_by_name' => $assignment->assignedBy?->name,
            'task' => $task ? [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'priority' => $task->priority,
                'due_at' => $task->due_at?->toISOString(),
                'creator_name' => $task->creator?->name,
                'cancelled_at' => $task->cancelled_at?->toISOString(),
            ] : null,
            'updates' => $assignment->updates->map(fn ($update) => [
                'id' => $update->id,
                'type' => $update->type,
                'body' => $update->body,
                'created_at' => $update->created_at?->toISOString(),
                'author_name' => $this->updateAuthorName($update, $assignment),
            ])->all(),
            'history' => $assignment->histories->map(fn ($history) => [
                'id' => $history->id,
                'actor_name' => $history->actor_name,
                'action' => $history->action,
                'old_values' => $history->old_values,
                'new_values' => $history->new_values,
                'created_at' => $history->created_at?->toISOString(),
            ])->all(),
        ];
    }

    private function updateAuthorName(EmployeeTaskUpdate $update, EmployeeTaskAssignment $assignment): ?string
    {
        if ($update->author) {
            return $update->author->name;
        }

        $history = $assignment->histories->first(function ($history) use ($update) {
            if (in_array($update->type, ['progress', 'assistance'], true)) {
                return $history->action === $update->type.'_added'
                    && ($history->new_values['update_id'] ?? null) === $update->id;
            }

            return $update->type === 'completion'
                && $history->action === 'status_changed'
                && ($history->new_values['status'] ?? null) === 'completed';
        });

        return $history?->actor_name;
    }
}
