@extends('layouts.admin')
@section('title', 'Task Management')
@section('content')
@php
    $statusLabels = ['pending' => 'Pending', 'acknowledged' => 'Acknowledged', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    $statusClasses = ['pending' => 'bg-amber-100 text-amber-800', 'acknowledged' => 'bg-sky-100 text-sky-800', 'in_progress' => 'bg-indigo-100 text-indigo-800', 'completed' => 'bg-emerald-100 text-emerald-800', 'cancelled' => 'bg-slate-200 text-slate-700'];
    $priorityClasses = ['low' => 'bg-slate-100 text-slate-700', 'normal' => 'bg-blue-100 text-blue-700', 'high' => 'bg-orange-100 text-orange-800', 'urgent' => 'bg-rose-100 text-rose-800'];
@endphp
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div><h1 class="text-2xl font-extrabold text-slate-900">Task Management</h1><p class="text-xs text-slate-500 mt-1">Manage general employee tasks and review assignment activity.</p></div>
        <a href="{{ route('admin.task-management.create') }}" class="inline-flex justify-center bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-2.5 px-4 rounded-xl">Create task</a>
    </div>

    <section aria-label="Task summary" class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-7 gap-3">
        @foreach([['Total tasks', 'tasks', 'indigo'], ['Pending assignments', 'pending', 'amber'], ['Acknowledged assignments', 'acknowledged', 'sky'], ['In-progress assignments', 'in_progress', 'blue'], ['Completed assignment episodes', 'completed', 'emerald'], ['Overdue current assignments', 'overdue', 'rose'], ['Cancelled tasks', 'cancelled', 'slate']] as [$label, $key, $color])
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm"><p class="text-[10px] uppercase tracking-wide font-extrabold text-slate-500">{{ $label }}</p><p class="text-2xl font-black text-{{ $color }}-700 mt-1">{{ number_format($summary[$key]) }}</p>@if(in_array($key, ['pending', 'acknowledged', 'in_progress', 'completed', 'overdue'], true))<p class="text-[10px] text-slate-400 mt-1">{{ $key === 'completed' ? 'Includes completed history' : ($key === 'overdue' ? 'Current open episodes' : 'Current open episodes only') }}</p>@endif</div>
        @endforeach
    </section>

    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
        <form method="GET" action="{{ route('admin.task-management.index') }}" class="grid sm:grid-cols-2 xl:grid-cols-4 gap-3 items-end">
            <div class="sm:col-span-2"><label for="search" class="block text-[11px] font-bold text-slate-600 mb-1">Search title or description</label><input id="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search tasks" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"></div>
            <div><label for="employee_id" class="block text-[11px] font-bold text-slate-600 mb-1">Employee</label><select id="employee_id" name="employee_id" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"><option value="">All employees</option>@foreach($employeeOptions as $employee)<option value="{{ $employee['id'] }}" @selected(($filters['employee_id'] ?? '') == $employee['id'])>{{ $employee['name'] }} · {{ $employee['employee_id'] }}</option>@endforeach</select></div>
            <div><label for="department_id" class="block text-[11px] font-bold text-slate-600 mb-1">Department</label><select id="department_id" name="department_id" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"><option value="">All departments</option>@foreach($departments as $department)<option value="{{ $department['id'] }}" @selected(($filters['department_id'] ?? '') == $department['id'])>{{ $department['name'] }}</option>@endforeach</select></div>
            <div><label for="status" class="block text-[11px] font-bold text-slate-600 mb-1">Assignment status</label><select id="status" name="status" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"><option value="">Any status</option>@foreach($statusLabels as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div><label for="priority" class="block text-[11px] font-bold text-slate-600 mb-1">Priority</label><select id="priority" name="priority" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"><option value="">Any priority</option>@foreach(['low','normal','high','urgent'] as $priority)<option value="{{ $priority }}" @selected(($filters['priority'] ?? '') === $priority)>{{ ucfirst($priority) }}</option>@endforeach</select></div>
            <div><label for="overdue" class="block text-[11px] font-bold text-slate-600 mb-1">Overdue</label><select id="overdue" name="overdue" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"><option value="">Any</option><option value="1" @selected(($filters['overdue'] ?? '') === '1')>Overdue assignments</option><option value="0" @selected(($filters['overdue'] ?? '') === '0')>No overdue assignments</option></select></div>
            <div><label for="from" class="block text-[11px] font-bold text-slate-600 mb-1">Created from</label><input id="from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"></div>
            <div><label for="to" class="block text-[11px] font-bold text-slate-600 mb-1">Created to</label><input id="to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"></div>
            <div class="flex gap-2"><button class="bg-slate-900 text-white px-4 py-2 rounded-lg text-xs font-bold">Apply filters</button><a href="{{ route('admin.task-management.index') }}" class="px-3 py-2 text-xs font-bold text-slate-600">Clear</a></div>
        </form>
        <p class="text-[10px] text-slate-400 mt-3">Date range uses task creation dates. Pending, acknowledged, in-progress, and overdue counts use current open assignment episodes only. Completed counts include completed historical episodes; employee totals count distinct people ever assigned to each task.</p>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto"><table class="w-full text-left text-xs min-w-[900px]">
            <thead class="bg-slate-100 text-[10px] uppercase text-slate-500"><tr><th class="p-3.5">Task</th><th class="p-3.5">Priority</th><th class="p-3.5">Employees</th><th class="p-3.5">Assignment progress</th><th class="p-3.5">Due</th><th class="p-3.5">Created</th><th class="p-3.5">Task state</th><th class="p-3.5 text-right">Action</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($tasks as $task)
                @php
                    $activeTotal = $task->pending_assignments_count + $task->acknowledged_assignments_count + $task->in_progress_assignments_count;
                    $taskState = $task->cancelled_at ? 'Cancelled' : ($activeTotal === 0 && $task->completed_assignments_count > 0 ? 'Completed' : ($activeTotal === 0 ? 'Unassigned' : 'Active'));
                    $overdue = $task->due_at !== null
                        && $task->due_at->isBefore(now())
                        && ! $task->cancelled_at
                        && $task->activeAssignments->contains(fn ($assignment) => in_array($assignment->status, ['pending', 'acknowledged', 'in_progress'], true));
                @endphp
                <tr class="hover:bg-slate-50 align-top">
                    <td class="p-3.5 max-w-sm"><a href="{{ route('admin.task-management.show', $task) }}" class="font-extrabold text-slate-900 hover:text-indigo-700">{{ $task->title }}</a><p class="text-slate-500 mt-1 line-clamp-2">{{ $task->description }}</p></td>
                    <td class="p-3.5"><span class="px-2 py-1 rounded-full font-bold capitalize {{ $priorityClasses[$task->priority] ?? 'bg-slate-100 text-slate-700' }}">{{ $task->priority }}</span></td>
                    <td class="p-3.5">{{ $task->assigned_employees_count }}</td>
                    <td class="p-3.5 space-y-1"><div><span class="px-2 py-1 rounded-full font-bold {{ $statusClasses['pending'] }}">{{ $task->pending_assignments_count }} pending</span></div><div class="text-[10px] text-slate-500">{{ $task->acknowledged_assignments_count }} acknowledged · {{ $task->in_progress_assignments_count }} in progress · {{ $task->completed_assignments_count }} completed</div></td>
                    <td class="p-3.5 whitespace-nowrap">{{ $task->due_at?->format('M j, Y g:i A') ?? '—' }} @if($overdue)<div class="text-[10px] font-bold text-rose-700 mt-1">Overdue</div>@endif</td>
                    <td class="p-3.5 whitespace-nowrap">{{ $task->created_at?->format('M j, Y') }}</td>
                    <td class="p-3.5"><span class="px-2 py-1 rounded-full font-bold {{ $task->cancelled_at ? $statusClasses['cancelled'] : ($taskState === 'Completed' ? $statusClasses['completed'] : 'bg-indigo-100 text-indigo-800') }}">{{ $taskState }}</span></td>
                    <td class="p-3.5 text-right"><a href="{{ route('admin.task-management.show', $task) }}" class="font-bold text-indigo-600">View</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="p-10 text-center text-slate-400">No tasks match these filters.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="p-4 border-t border-slate-100">{{ $tasks->links() }}</div>
    </div>

    <section class="bg-white rounded-xl border border-slate-200 shadow-sm">
        <div class="p-4 border-b border-slate-100"><h2 class="font-extrabold text-slate-900">Recent task activity</h2><p class="text-[11px] text-slate-500 mt-1">Latest recorded task and assignment events</p></div>
        <div class="divide-y divide-slate-100">
            @forelse($recentActivity as $event)
                <a href="{{ route('admin.task-management.show', $event->employee_task_id) }}" class="flex flex-col sm:flex-row sm:items-center justify-between gap-1 p-4 hover:bg-slate-50"><span class="text-xs text-slate-700"><strong>{{ $event->actor_name }}</strong> · {{ str_replace('_', ' ', $event->action) }} · <strong>{{ $event->title }}</strong></span><time class="text-[10px] text-slate-400">{{ \Illuminate\Support\Carbon::parse($event->created_at)->format('M j, Y g:i A') }}</time></a>
            @empty<p class="p-5 text-xs text-slate-500">No task activity has been recorded.</p>@endforelse
        </div>
    </section>
</div>
@endsection
