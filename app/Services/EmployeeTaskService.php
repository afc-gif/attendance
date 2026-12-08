<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskAssignment;
use App\Models\EmployeeTaskHistory;
use App\Models\EmployeeTaskUpdate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeTaskService
{
    public function createTask(User $actor, array $attributes, array $employeeIds): EmployeeTask
    {
        return DB::transaction(function () use ($actor, $attributes, $employeeIds) {
            $this->assertEmployeesExist($employeeIds);
            $task = EmployeeTask::create([
                'title' => $attributes['title'],
                'description' => $attributes['description'],
                'priority' => $attributes['priority'] ?? 'normal',
                'due_at' => $attributes['due_at'] ?? null,
                'created_by' => $actor->id,
            ]);
            $this->recordHistory($task, null, $actor, 'task_created', null, $task->only(['title', 'description', 'priority', 'due_at']));
            $this->addAssignments($task, $employeeIds, $actor);

            return $task->load(['creator', 'assignments']);
        });
    }

    public function updateTask(EmployeeTask $task, User $actor, array $attributes): EmployeeTask
    {
        return DB::transaction(function () use ($task, $actor, $attributes) {
            $task = EmployeeTask::query()->lockForUpdate()->findOrFail($task->id);
            if ($task->isCancelled()) {
                throw ValidationException::withMessages(['task' => 'Cancelled tasks cannot be edited.']);
            }
            $fields = array_intersect_key($attributes, array_flip(['title', 'description', 'priority', 'due_at']));
            $old = $task->only(array_keys($fields));
            $task->update($fields);
            $this->recordHistory($task, null, $actor, 'task_updated', $old, $task->only(array_keys($fields)));

            return $task->refresh();
        });
    }

    /** Close removed active assignments and create separate records for new assignment episodes. */
    public function changeAssignments(EmployeeTask $task, array $employeeIds, User $actor): EmployeeTask
    {
        return DB::transaction(function () use ($task, $employeeIds, $actor) {
            $task = EmployeeTask::query()->lockForUpdate()->findOrFail($task->id);
            if ($task->isCancelled()) {
                throw ValidationException::withMessages(['task' => 'Cancelled tasks cannot be reassigned.']);
            }
            $requested = array_values(array_unique(array_map('intval', $employeeIds)));
            $this->assertEmployeesExist($requested);
            $active = $task->activeAssignments()->lockForUpdate()->get()->keyBy('employee_id');
            $now = now();

            foreach ($active as $employeeId => $assignment) {
                if (! in_array((int) $employeeId, $requested, true)) {
                    $old = ['status' => $assignment->status, 'ended_at' => null];
                    $newStatus = $assignment->status === 'completed' ? 'completed' : 'cancelled';
                    $assignment->update(['status' => $newStatus, 'ended_at' => $now]);
                    $this->recordHistory($task, $assignment, $actor, 'assignment_ended', $old, ['status' => $newStatus, 'ended_at' => $now->toISOString()]);
                }
            }

            $newIds = array_values(array_filter($requested, fn ($id) => ! $active->has($id)));
            $this->addAssignments($task, $newIds, $actor);

            return $task->fresh(['assignments.employee', 'histories']);
        });
    }

    public function transition(EmployeeTaskAssignment $assignment, string $to, User $actor, ?string $completionNotes = null): EmployeeTaskAssignment
    {
        return DB::transaction(function () use ($assignment, $to, $actor, $completionNotes) {
            $assignment = EmployeeTaskAssignment::query()->lockForUpdate()->with('task')->findOrFail($assignment->id);
            $allowed = [
                'pending' => ['acknowledged'],
                'acknowledged' => ['in_progress'],
                'in_progress' => ['completed'],
                'completed' => [],
                'cancelled' => [],
            ];
            if (! in_array($to, $allowed[$assignment->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => "Cannot transition assignment from {$assignment->status} to {$to}."]);
            }
            if ($to === 'completed' && blank($completionNotes)) {
                throw ValidationException::withMessages(['completion_notes' => 'Completion notes are required.']);
            }
            if ($assignment->ended_at || $assignment->task->isCancelled()) {
                throw ValidationException::withMessages(['status' => 'This assignment is no longer active.']);
            }

            $oldStatus = $assignment->status;
            $values = ['status' => $to];
            if ($to === 'acknowledged') $values['acknowledged_at'] = now();
            if ($to === 'in_progress') $values['started_at'] = now();
            if ($to === 'completed') {
                $values['completed_at'] = now();
                $values['completion_notes'] = trim($completionNotes);
                $values['ended_at'] = now();
            }
            $assignment->update($values);
            if ($to === 'completed') {
                EmployeeTaskUpdate::create([
                    'employee_task_assignment_id' => $assignment->id,
                    'author_user_id' => $actor->id,
                    'type' => 'completion',
                    'body' => trim($completionNotes),
                    'created_at' => now(),
                ]);
            }
            $this->recordHistory($assignment->task, $assignment, $actor, 'status_changed', ['status' => $oldStatus], ['status' => $to]);

            return $assignment->fresh(['task', 'employee', 'updates', 'histories']);
        });
    }

    public function addProgressUpdate(EmployeeTaskAssignment $assignment, User $actor, string $body): EmployeeTaskUpdate
    {
        return $this->addUpdate($assignment, $actor, 'progress', $body);
    }

    public function requestAssistance(EmployeeTaskAssignment $assignment, User $actor, string $body): EmployeeTaskUpdate
    {
        return $this->addUpdate($assignment, $actor, 'assistance', $body);
    }

    public function cancelTask(EmployeeTask $task, User $actor): EmployeeTask
    {
        return DB::transaction(function () use ($task, $actor) {
            $task = EmployeeTask::query()->lockForUpdate()->findOrFail($task->id);
            if ($task->isCancelled()) {
                throw ValidationException::withMessages(['task' => 'Task is already cancelled.']);
            }
            $now = now();
            $task->update(['cancelled_at' => $now, 'cancelled_by' => $actor->id]);
            $this->recordHistory($task, null, $actor, 'task_cancelled', null, ['cancelled_at' => $now->toISOString()]);
            foreach ($task->activeAssignments()->lockForUpdate()->get() as $assignment) {
                if ($assignment->status === 'completed') continue;
                $previous = $assignment->status;
                $assignment->update(['status' => 'cancelled', 'ended_at' => $now]);
                $this->recordHistory($task, $assignment, $actor, 'assignment_cancelled', ['status' => $previous], ['status' => 'cancelled', 'ended_at' => $now->toISOString()]);
            }

            return $task->fresh(['assignments', 'histories']);
        });
    }

    private function addUpdate(EmployeeTaskAssignment $assignment, User $actor, string $type, string $body): EmployeeTaskUpdate
    {
        return DB::transaction(function () use ($assignment, $actor, $type, $body) {
            $assignment = EmployeeTaskAssignment::query()->lockForUpdate()->with('task')->findOrFail($assignment->id);
            if ($assignment->ended_at || in_array($assignment->status, ['completed', 'cancelled'], true) || $assignment->task->isCancelled()) {
                throw ValidationException::withMessages(['update' => 'Updates cannot be added to a closed assignment.']);
            }
            if ($type === 'progress' && $assignment->status !== 'in_progress') {
                throw ValidationException::withMessages(['update' => 'Progress updates are allowed after work has started.']);
            }
            $body = trim($body);
            if ($body === '') throw ValidationException::withMessages(['body' => 'An update cannot be empty.']);
            $update = EmployeeTaskUpdate::create([
                'employee_task_assignment_id' => $assignment->id,
                'author_user_id' => $actor->id,
                'type' => $type,
                'body' => $body,
                'created_at' => now(),
            ]);
            $this->recordHistory($assignment->task, $assignment, $actor, $type.'_added', null, ['update_id' => $update->id, 'body' => $body]);

            return $update;
        });
    }

    private function addAssignments(EmployeeTask $task, array $employeeIds, User $actor): void
    {
        foreach (array_values(array_unique(array_map('intval', $employeeIds))) as $employeeId) {
            $assignment = EmployeeTaskAssignment::create([
                'employee_task_id' => $task->id,
                'employee_id' => $employeeId,
                'assigned_by' => $actor->id,
                'assigned_at' => now(),
                'status' => 'pending',
            ]);
            $this->recordHistory($task, $assignment, $actor, 'assignment_created', null, ['employee_id' => $employeeId, 'status' => 'pending']);
        }
    }

    private function assertEmployeesExist(array $employeeIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $employeeIds)));
        if (count($ids) !== Employee::whereIn('id', $ids)->count()) {
            throw ValidationException::withMessages(['employee_ids' => 'One or more selected employees do not exist.']);
        }
    }

    private function recordHistory(EmployeeTask $task, ?EmployeeTaskAssignment $assignment, User $actor, string $action, ?array $old, ?array $new): void
    {
        EmployeeTaskHistory::create([
            'employee_task_id' => $task->id,
            'employee_task_assignment_id' => $assignment?->id,
            'actor_user_id' => $actor->id,
            'actor_name' => $actor->name,
            'action' => $action,
            'old_values' => $old,
            'new_values' => $new,
            'created_at' => now(),
        ]);
    }
}
