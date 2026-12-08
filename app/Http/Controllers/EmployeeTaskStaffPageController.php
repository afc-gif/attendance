<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeTaskAssignment;
use App\Models\EmployeeTaskUpdate;
use App\Services\EmployeeTaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmployeeTaskStaffPageController extends Controller
{
    public function index(Request $request): View
    {
        $employee = $this->employeeFor($request);
        $assignments = EmployeeTaskAssignment::query()
            ->with(['task.creator:id,name', 'assignedBy:id,name', 'updates.author:id,name', 'histories'])
            ->where('employee_id', $employee->id)
            ->whereHas('task')
            ->orderByRaw('CASE WHEN ended_at IS NULL THEN 0 ELSE 1 END')
            ->latest('assigned_at')
            ->paginate(15)
            ->withQueryString();
        $assignments->through(fn (EmployeeTaskAssignment $assignment) => $this->assignmentViewData($assignment));

        $ownedAssignments = EmployeeTaskAssignment::query()->where('employee_id', $employee->id);
        $summary = [
            'pending' => (clone $ownedAssignments)->whereNull('ended_at')->where('status', 'pending')->count(),
            'acknowledged' => (clone $ownedAssignments)->whereNull('ended_at')->where('status', 'acknowledged')->count(),
            'in_progress' => (clone $ownedAssignments)->whereNull('ended_at')->where('status', 'in_progress')->count(),
            'completed' => (clone $ownedAssignments)->where('status', 'completed')->count(),
        ];

        return view('staff.tasks.index', compact('assignments', 'summary'));
    }

    public function show(Request $request, int $assignment): View
    {
        $employee = $this->employeeFor($request);
        $record = $this->assignmentFor($request, $assignment)->load([
            'task.creator:id,name', 'assignedBy:id,name', 'updates.author:id,name', 'histories',
        ]);
        abort_if(! $record->task, 404);

        $episodes = EmployeeTaskAssignment::query()
            ->with(['updates.author:id,name', 'histories'])
            ->where('employee_id', $employee->id)
            ->where('employee_task_id', $record->employee_task_id)
            ->orderBy('assigned_at')
            ->orderBy('id')
            ->get();

        return view('staff.tasks.show', [
            'assignment' => $this->assignmentViewData($record),
            'episodes' => $episodes->map(fn (EmployeeTaskAssignment $episode) => $this->episodeViewData($episode)),
        ]);
    }

    public function acknowledge(Request $request, int $assignment, EmployeeTaskService $service): RedirectResponse
    {
        $record = $this->assignmentFor($request, $assignment);
        $service->transition($record, 'acknowledged', $request->user());

        return $this->backToAssignment($record, 'Task acknowledged.');
    }

    public function start(Request $request, int $assignment, EmployeeTaskService $service): RedirectResponse
    {
        $record = $this->assignmentFor($request, $assignment);
        $service->transition($record, 'in_progress', $request->user());

        return $this->backToAssignment($record, 'Task started.');
    }

    public function update(Request $request, int $assignment, EmployeeTaskService $service): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:progress,assistance'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $record = $this->assignmentFor($request, $assignment);

        if ($data['type'] === 'progress') {
            $service->addProgressUpdate($record, $request->user(), $data['body']);
            $message = 'Progress update submitted.';
        } else {
            $service->requestAssistance($record, $request->user(), $data['body']);
            $message = 'Assistance request sent.';
        }

        return $this->backToAssignment($record, $message);
    }

    public function complete(Request $request, int $assignment, EmployeeTaskService $service): RedirectResponse
    {
        $data = $request->validate(['completion_notes' => ['required', 'string', 'max:10000']]);
        $record = $this->assignmentFor($request, $assignment);
        $service->transition($record, 'completed', $request->user(), $data['completion_notes']);

        return $this->backToAssignment($record, 'Completion submitted.');
    }

    private function employeeFor(Request $request): Employee
    {
        $employee = $request->user()?->hrEmployee;
        abort_if(! $employee, 403, 'No HR employee record is linked to this account.');

        return $employee;
    }

    private function assignmentFor(Request $request, int $assignmentId): EmployeeTaskAssignment
    {
        return EmployeeTaskAssignment::query()
            ->where('employee_id', $this->employeeFor($request)->id)
            ->findOrFail($assignmentId);
    }

    private function backToAssignment(EmployeeTaskAssignment $assignment, string $message): RedirectResponse
    {
        return redirect()->route('staff.my-tasks.show', $assignment->id)->with('success', $message);
    }

    /** @return array<string, mixed> */
    private function assignmentViewData(EmployeeTaskAssignment $assignment): array
    {
        $assignment->loadMissing(['task.creator:id,name', 'assignedBy:id,name', 'updates.author:id,name', 'histories']);

        return [
            'id' => $assignment->id,
            'status' => $assignment->status,
            'assigned_at' => $assignment->assigned_at,
            'acknowledged_at' => $assignment->acknowledged_at,
            'started_at' => $assignment->started_at,
            'completed_at' => $assignment->completed_at,
            'completion_notes' => $assignment->completion_notes,
            'ended_at' => $assignment->ended_at,
            'is_overdue' => $assignment->isOverdue(),
            'assigned_by_name' => $assignment->assignedBy?->name,
            'task' => $assignment->task ? [
                'id' => $assignment->task->id,
                'title' => $assignment->task->title,
                'description' => $assignment->task->description,
                'priority' => $assignment->task->priority,
                'due_at' => $assignment->task->due_at,
                'creator_name' => $assignment->task->creator?->name,
                'cancelled_at' => $assignment->task->cancelled_at,
            ] : null,
            'updates' => $assignment->updates->map(fn (EmployeeTaskUpdate $update) => [
                'id' => $update->id,
                'type' => $update->type,
                'body' => $update->body,
                'created_at' => $update->created_at,
                'author_name' => $this->updateAuthorName($update, $assignment),
            ])->all(),
            'history' => $assignment->histories->map(fn ($history) => [
                'actor_name' => $history->actor_name,
                'action' => $history->action,
                'old_values' => $history->old_values,
                'new_values' => $history->new_values,
                'created_at' => $history->created_at,
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function episodeViewData(EmployeeTaskAssignment $assignment): array
    {
        return [
            'id' => $assignment->id,
            'status' => $assignment->status,
            'assigned_at' => $assignment->assigned_at,
            'ended_at' => $assignment->ended_at,
            'acknowledged_at' => $assignment->acknowledged_at,
            'started_at' => $assignment->started_at,
            'completed_at' => $assignment->completed_at,
            'completion_notes' => $assignment->completion_notes,
            'updates' => $assignment->updates->map(fn (EmployeeTaskUpdate $update) => [
                'type' => $update->type,
                'body' => $update->body,
                'created_at' => $update->created_at,
                'author_name' => $this->updateAuthorName($update, $assignment),
            ])->all(),
            'history' => $assignment->histories->map(fn ($history) => [
                'actor_name' => $history->actor_name,
                'action' => $history->action,
                'created_at' => $history->created_at,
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
