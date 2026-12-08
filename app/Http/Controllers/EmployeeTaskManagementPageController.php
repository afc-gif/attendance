<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeTask;
use App\Models\EmployeeTaskAssignment;
use App\Models\HrDepartment;
use App\Services\EmployeeTaskService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeTaskManagementPageController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'department_id' => ['nullable', 'integer', 'exists:hr_departments,id'],
            'status' => ['nullable', Rule::in(EmployeeTaskAssignment::STATUSES)],
            'priority' => ['nullable', Rule::in(EmployeeTask::PRIORITIES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'overdue' => ['nullable', Rule::in(['0', '1'])],
        ]);

        $tasks = EmployeeTask::query()
            ->select('employee_tasks.*')
            ->selectSub(
                EmployeeTaskAssignment::query()->selectRaw('COUNT(DISTINCT employee_id)')
                    ->whereColumn('employee_task_id', 'employee_tasks.id'),
                'assigned_employees_count'
            )
            ->withCount([
                'assignments as pending_assignments_count' => fn (Builder $query) => $query->whereNull('ended_at')->where('status', 'pending'),
                'assignments as acknowledged_assignments_count' => fn (Builder $query) => $query->whereNull('ended_at')->where('status', 'acknowledged'),
                'assignments as in_progress_assignments_count' => fn (Builder $query) => $query->whereNull('ended_at')->where('status', 'in_progress'),
                'assignments as completed_assignments_count' => fn (Builder $query) => $query->where('status', 'completed'),
                'assignments as cancelled_assignments_count' => fn (Builder $query) => $query->where('status', 'cancelled'),
            ])
            ->when(filled($filters['search'] ?? null), fn (Builder $query) => $query->where(function (Builder $search) use ($filters) {
                $search->where('title', 'like', '%'.$filters['search'].'%')
                    ->orWhere('description', 'like', '%'.$filters['search'].'%');
            }))
            ->when(isset($filters['priority']), fn (Builder $query) => $query->where('priority', $filters['priority']))
            ->when(isset($filters['from']), fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->when(isset($filters['employee_id']) || isset($filters['department_id']) || isset($filters['status']),
                fn (Builder $query) => $query->whereHas('assignments', fn (Builder $assignment) => $this->applyAssignmentFilters($assignment, $filters)))
            ->when(($filters['overdue'] ?? null) === '1', fn (Builder $query) => $query->whereHas('activeAssignments', fn (Builder $assignment) => $this->applyOverdueConstraint($assignment)))
            ->when(($filters['overdue'] ?? null) === '0', fn (Builder $query) => $query->whereDoesntHave('activeAssignments', fn (Builder $assignment) => $this->applyOverdueConstraint($assignment)))
            ->with(['activeAssignments.employee:id,employee_id,first_name,middle_name,last_name,department_id', 'activeAssignments.employee.department:id,name'])
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $summary = [
            'tasks' => EmployeeTask::count(),
            'pending' => EmployeeTaskAssignment::whereNull('ended_at')->where('status', 'pending')->count(),
            'acknowledged' => EmployeeTaskAssignment::whereNull('ended_at')->where('status', 'acknowledged')->count(),
            'in_progress' => EmployeeTaskAssignment::whereNull('ended_at')->where('status', 'in_progress')->count(),
            'completed' => EmployeeTaskAssignment::where('status', 'completed')->count(),
            'overdue' => EmployeeTaskAssignment::query()->whereNull('ended_at')
                ->whereIn('status', ['pending', 'acknowledged', 'in_progress'])
                ->whereHas('task', fn (Builder $task) => $task->whereNull('cancelled_at')->whereNotNull('due_at')->where('due_at', '<', now()))
                ->count(),
            'cancelled' => EmployeeTask::whereNotNull('cancelled_at')->count(),
        ];

        $recentActivity = DB::table('employee_task_histories as history')
            ->join('employee_tasks as tasks', 'tasks.id', '=', 'history.employee_task_id')
            ->whereNull('tasks.deleted_at')
            ->orderByDesc('history.created_at')
            ->limit(8)
            ->get(['history.id', 'history.actor_name', 'history.action', 'history.created_at', 'history.employee_task_id', 'tasks.title']);

        return view('admin.tasks.index', [
            'tasks' => $tasks,
            'summary' => $summary,
            'recentActivity' => $recentActivity,
            'departments' => $this->departmentOptions(),
            'employeeOptions' => $this->employeeOptions(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('admin.tasks.create', [
            'employeeOptions' => $this->employeeOptions(),
            'departments' => $this->departmentOptions(),
            'taskModel' => null,
            'selectedEmployeeIds' => [],
        ]);
    }

    public function store(Request $request, EmployeeTaskService $service): RedirectResponse
    {
        $data = $this->validatedTaskData($request, true);
        $employeeIds = $data['employee_ids'];
        unset($data['employee_ids']);
        $task = $service->createTask($request->user(), $data, $employeeIds);

        return redirect()->route('admin.task-management.show', $task)->with('success', 'Task created and assigned.');
    }

    public function show(EmployeeTask $task): View
    {
        $task->load([
            'creator:id,name',
            'cancelledBy:id,name',
            'assignments' => fn ($query) => $query->orderBy('assigned_at')->orderBy('id'),
            'assignments.employee:id,employee_id,first_name,middle_name,last_name,department_id,user_id',
            'assignments.employee.department:id,name',
            'assignments.assignedBy:id,name',
            'assignments.updates',
            'assignments.updates.author:id,name',
            'assignments.histories',
            'histories',
        ]);

        return view('admin.tasks.show', [
            'task' => $this->taskViewData($task),
            'canEdit' => ! $task->isCancelled(),
        ]);
    }

    public function edit(EmployeeTask $task): View
    {
        abort_if($task->isCancelled(), 404);

        $task->load(['activeAssignments:id,employee_task_id,employee_id', 'activeAssignments.employee:id,employee_id,first_name,middle_name,last_name,department_id']);

        return view('admin.tasks.edit', [
            'taskModel' => $task,
            'employeeOptions' => $this->employeeOptions(),
            'departments' => $this->departmentOptions(),
            'selectedEmployeeIds' => $task->activeAssignments->pluck('employee_id')->all(),
        ]);
    }

    public function update(Request $request, EmployeeTask $task, EmployeeTaskService $service): RedirectResponse
    {
        $data = $this->validatedTaskData($request, false);
        $service->updateTask($task, $request->user(), $data);

        return redirect()->route('admin.task-management.show', $task)->with('success', 'Task details updated.');
    }

    public function assignments(Request $request, EmployeeTask $task, EmployeeTaskService $service): RedirectResponse
    {
        $data = $request->validate([
            'employee_ids' => ['sometimes', 'array'],
            'employee_ids.*' => ['required', 'integer', 'distinct', 'exists:employees,id'],
        ]);
        $service->changeAssignments($task, $data['employee_ids'] ?? [], $request->user());

        return redirect()->route('admin.task-management.show', $task)->with('success', 'Assignments updated. Previous assignment episodes remain in the history.');
    }

    public function cancel(Request $request, EmployeeTask $task, EmployeeTaskService $service): RedirectResponse
    {
        $service->cancelTask($task, $request->user());

        return redirect()->route('admin.task-management.show', $task)->with('success', 'Task cancelled. Assignment and audit history has been preserved.');
    }

    /** @return array<string, mixed> */
    private function validatedTaskData(Request $request, bool $creating): array
    {
        return $request->validate([
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'description' => [$creating ? 'required' : 'sometimes', 'string', 'max:20000'],
            'priority' => [$creating ? 'required' : 'sometimes', Rule::in(EmployeeTask::PRIORITIES)],
            'due_at' => ['sometimes', 'nullable', 'date'],
            ...($creating ? [
                'employee_ids' => ['required', 'array', 'min:1'],
                'employee_ids.*' => ['required', 'integer', 'distinct', 'exists:employees,id'],
            ] : []),
        ]);
    }

    private function applyAssignmentFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when(isset($filters['employee_id']), fn (Builder $q) => $q->where('employee_id', $filters['employee_id']))
            ->when(isset($filters['department_id']), fn (Builder $q) => $q->whereHas('employee', fn (Builder $employee) => $employee->where('department_id', $filters['department_id'])))
            ->when(isset($filters['status']), function (Builder $q) use ($filters) {
                $filters['status'] === 'cancelled'
                    ? $q->where('status', 'cancelled')
                    : $q->where('status', $filters['status']);
            });
    }

    private function applyOverdueConstraint(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'acknowledged', 'in_progress'])
            ->whereHas('task', fn (Builder $task) => $task->whereNull('cancelled_at')->whereNotNull('due_at')->where('due_at', '<', now()));
    }

    /** @return array<int, array{id:int,name:string}> */
    private function departmentOptions(): array
    {
        return HrDepartment::query()->where('is_active', true)->orderBy('company')->orderBy('name')
            ->get(['id', 'company', 'name'])
            ->map(fn (HrDepartment $department) => ['id' => $department->id, 'name' => trim($department->company.' · '.$department->name, ' ·')])
            ->all();
    }

    /** @return array<int, array{id:int,employee_id:string,name:string,department_name:?string,has_user_account:bool,department_id:?int}> */
    private function employeeOptions(): array
    {
        return Employee::query()->with('department:id,name')->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'employee_id', 'first_name', 'middle_name', 'last_name', 'department_id', 'user_id'])
            ->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'employee_id' => (string) $employee->employee_id,
                'name' => $employee->full_name,
                'department_name' => $employee->department?->name,
                'has_user_account' => $employee->user_id !== null,
                'department_id' => $employee->department_id,
            ])->all();
    }

    /** @return array<string, mixed> */
    private function taskViewData(EmployeeTask $task): array
    {
        return [
            'id' => $task->id,
            'title' => $task->title,
            'description' => $task->description,
            'priority' => $task->priority,
            'due_at' => $task->due_at,
            'created_at' => $task->created_at,
            'cancelled_at' => $task->cancelled_at,
            'creator_name' => $task->creator?->name,
            'cancelled_by_name' => $task->cancelledBy?->name,
            'assignments' => $task->assignments->map(function (EmployeeTaskAssignment $assignment) {
                $employee = $assignment->employee;

                return [
                    'id' => $assignment->id,
                    'employee' => $employee ? [
                        'id' => $employee->id,
                        'employee_id' => $employee->employee_id,
                        'name' => $employee->full_name,
                        'department_name' => $employee->department?->name,
                        'has_user_account' => $employee->user_id !== null,
                    ] : null,
                    'status' => $assignment->status,
                    'assigned_at' => $assignment->assigned_at,
                    'acknowledged_at' => $assignment->acknowledged_at,
                    'started_at' => $assignment->started_at,
                    'completed_at' => $assignment->completed_at,
                    'completion_notes' => $assignment->completion_notes,
                    'ended_at' => $assignment->ended_at,
                    'assigned_by_name' => $assignment->assignedBy?->name,
                    'updates' => $assignment->updates->map(fn ($update) => [
                        'type' => $update->type,
                        'body' => $update->body,
                        'created_at' => $update->created_at,
                        'author_name' => $update->author?->name,
                    ])->all(),
                    'history' => $assignment->histories->map(fn ($history) => [
                        'actor_name' => $history->actor_name,
                        'action' => $history->action,
                        'old_values' => $history->old_values,
                        'new_values' => $history->new_values,
                        'created_at' => $history->created_at,
                    ])->all(),
                ];
            })->all(),
            'history' => $task->histories->map(fn ($history) => [
                'actor_name' => $history->actor_name,
                'action' => $history->action,
                'old_values' => $history->old_values,
                'new_values' => $history->new_values,
                'created_at' => $history->created_at,
            ])->all(),
        ];
    }
}
