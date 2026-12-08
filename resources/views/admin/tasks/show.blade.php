@extends('layouts.admin')
@section('title', $task['title'])
@section('content')
@php
    $statusClasses = ['pending' => 'bg-amber-100 text-amber-800', 'acknowledged' => 'bg-sky-100 text-sky-800', 'in_progress' => 'bg-indigo-100 text-indigo-800', 'completed' => 'bg-emerald-100 text-emerald-800', 'cancelled' => 'bg-slate-200 text-slate-700'];
    $statusLabels = ['pending' => 'Pending', 'acknowledged' => 'Acknowledged', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    $priorityClasses = ['low' => 'bg-slate-100 text-slate-700', 'normal' => 'bg-blue-100 text-blue-700', 'high' => 'bg-orange-100 text-orange-800', 'urgent' => 'bg-rose-100 text-rose-800'];
    $currentAssignments = collect($task['assignments'])->whereNull('ended_at');
    $assignmentHistory = collect($task['assignments'])->whereNotNull('ended_at');
@endphp
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
        <div><a href="{{ route('admin.task-management.index') }}" class="text-xs font-bold text-indigo-600">← Task Management</a><div class="flex flex-wrap items-center gap-2 mt-2"><h1 class="text-2xl font-extrabold text-slate-900">{{ $task['title'] }}</h1><span class="px-2 py-1 rounded-full text-[10px] font-extrabold uppercase {{ $priorityClasses[$task['priority']] ?? 'bg-slate-100 text-slate-700' }}">{{ $task['priority'] }}</span>@if($task['cancelled_at'])<span class="px-2 py-1 rounded-full text-[10px] font-extrabold bg-slate-200 text-slate-700">Cancelled</span>@endif</div><p class="text-xs text-slate-500 mt-2">Created by {{ $task['creator_name'] ?? 'Former user' }} · {{ $task['created_at']?->format('M j, Y g:i A') }}</p></div>
        @if($canEdit)<a href="{{ route('admin.task-management.edit', $task['id']) }}" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-2.5 px-4 rounded-xl text-center">Edit task</a>@endif
    </div>

    <section class="grid lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 bg-white p-5 rounded-xl border border-slate-200 shadow-sm"><h2 class="text-xs uppercase tracking-wide font-extrabold text-slate-500 mb-2">Description</h2><p class="text-sm text-slate-700 whitespace-pre-line">{{ $task['description'] }}</p></div>
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm space-y-3"><h2 class="text-xs uppercase tracking-wide font-extrabold text-slate-500">Task information</h2><div class="text-xs"><span class="text-slate-500">Deadline</span><p class="font-bold text-slate-800 mt-1">{{ $task['due_at']?->format('M j, Y g:i A') ?? 'No deadline' }}</p></div><div class="text-xs"><span class="text-slate-500">Created</span><p class="font-bold text-slate-800 mt-1">{{ $task['created_at']?->format('M j, Y g:i A') }}</p></div>@if($task['cancelled_at'])<div class="text-xs"><span class="text-slate-500">Cancelled</span><p class="font-bold text-slate-800 mt-1">{{ $task['cancelled_at']->format('M j, Y g:i A') }} by {{ $task['cancelled_by_name'] ?? 'Former user' }}</p></div>@endif</div>
    </section>

    @if($canEdit)
        <form method="POST" action="{{ route('admin.task-management.cancel', $task['id']) }}" onsubmit="return confirm('Cancel this task? Open assignments will be closed and task history will be preserved.');" class="flex justify-end">@csrf<button class="text-xs font-bold text-rose-700 border border-rose-200 bg-white hover:bg-rose-50 px-4 py-2.5 rounded-xl">Cancel task</button></form>
    @endif

    <section class="space-y-3">
        <div class="flex items-end justify-between"><div><h2 class="text-lg font-extrabold text-slate-900">Current assignments</h2><p class="text-xs text-slate-500">Each employee has an independent status.</p></div><span class="text-xs text-slate-500">{{ $currentAssignments->count() }} current</span></div>
        <div class="grid xl:grid-cols-2 gap-4">
            @forelse($currentAssignments as $assignment)
                <article class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="p-4 flex items-start justify-between gap-3 border-b border-slate-100">
                        <div><h3 class="font-extrabold text-sm text-slate-900">{{ $assignment['employee']['name'] ?? 'Employee record unavailable' }}</h3>@if($assignment['employee'])<p class="text-[11px] text-slate-500 mt-1">{{ $assignment['employee']['employee_id'] }} · {{ $assignment['employee']['department_name'] ?? 'No department' }}</p>@unless($assignment['employee']['has_user_account'])<span class="inline-block mt-1 text-[10px] font-bold text-amber-800 bg-amber-100 rounded-full px-2 py-0.5">No linked user account</span>@endunless @endif</div>
                        <span class="px-2 py-1 rounded-full text-[10px] font-extrabold {{ $statusClasses[$assignment['status']] ?? 'bg-slate-100 text-slate-700' }}">{{ $statusLabels[$assignment['status']] ?? ucfirst($assignment['status']) }}</span>
                    </div>
                    <div class="p-4 grid sm:grid-cols-2 gap-3 text-[11px]">
                        <div><span class="text-slate-400">Assigned</span><p class="font-bold text-slate-700">{{ $assignment['assigned_at']?->format('M j, Y g:i A') ?? '—' }}</p></div>
                        <div><span class="text-slate-400">Assigned by</span><p class="font-bold text-slate-700">{{ $assignment['assigned_by_name'] ?? 'Former user' }}</p></div>
                        <div><span class="text-slate-400">Acknowledged</span><p class="font-bold text-slate-700">{{ $assignment['acknowledged_at']?->format('M j, Y g:i A') ?? '—' }}</p></div>
                        <div><span class="text-slate-400">Started</span><p class="font-bold text-slate-700">{{ $assignment['started_at']?->format('M j, Y g:i A') ?? '—' }}</p></div>
                        @if($assignment['completed_at'])<div class="sm:col-span-2"><span class="text-slate-400">Completed</span><p class="font-bold text-slate-700">{{ $assignment['completed_at']->format('M j, Y g:i A') }}</p></div>@endif
                    </div>
                    @if($assignment['completion_notes'])<div class="px-4 pb-4"><p class="text-[10px] uppercase tracking-wide font-extrabold text-slate-400">Completion notes</p><p class="text-xs text-slate-700 mt-1 whitespace-pre-line">{{ $assignment['completion_notes'] }}</p></div>@endif
                    @if($assignment['updates'])
                        <div class="border-t border-slate-100 p-4"><h4 class="text-[10px] uppercase tracking-wide font-extrabold text-slate-500 mb-2">Progress and assistance</h4><div class="space-y-2">
                            @foreach($assignment['updates'] as $update)
                                <div class="rounded-lg {{ $update['type'] === 'assistance' ? 'bg-amber-50 border-amber-100' : ($update['type'] === 'completion' ? 'bg-emerald-50 border-emerald-100' : 'bg-slate-50 border-slate-100') }} border p-3"><div class="flex flex-wrap justify-between gap-2"><span class="text-[10px] font-extrabold uppercase text-slate-600">{{ $update['type'] === 'assistance' ? 'Assistance request' : ucfirst($update['type']) }} · {{ $update['author_name'] ?? 'Former user' }}</span><time class="text-[10px] text-slate-400">{{ $update['created_at']?->format('M j, Y g:i A') }}</time></div><p class="text-xs text-slate-700 mt-1 whitespace-pre-line">{{ $update['body'] }}</p></div>
                            @endforeach
                        </div></div>
                    @endif
                </article>
            @empty
                <div class="xl:col-span-2 bg-white p-8 rounded-xl border border-slate-200 text-center text-xs text-slate-500">There are no open assignment episodes.</div>
            @endforelse
        </div>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-100"><h2 class="font-extrabold text-slate-900">Assignment history</h2><p class="text-[11px] text-slate-500 mt-1">Ended assignment episodes remain recorded, including completed assignments.</p></div>
        <div class="overflow-x-auto"><table class="w-full text-left text-xs min-w-[650px]"><thead class="bg-slate-50 text-[10px] uppercase text-slate-500"><tr><th class="p-3">Employee</th><th class="p-3">Status</th><th class="p-3">Assigned</th><th class="p-3">Acknowledged</th><th class="p-3">Started</th><th class="p-3">Completed</th><th class="p-3">Episode ended</th></tr></thead><tbody class="divide-y divide-slate-100">
            @forelse($assignmentHistory as $assignment)
                <tr><td class="p-3 font-bold">{{ $assignment['employee']['name'] ?? 'Employee record unavailable' }}@if($assignment['employee'])<div class="text-[10px] text-slate-400 font-normal">{{ $assignment['employee']['employee_id'] }} · {{ $assignment['employee']['department_name'] ?? 'No department' }}</div>@unless($assignment['employee']['has_user_account'])<span class="inline-block mt-1 text-[10px] font-bold text-amber-800 bg-amber-100 rounded-full px-2 py-0.5">No linked user account</span>@endunless @endif</td><td class="p-3"><span class="px-2 py-1 rounded-full text-[10px] font-bold {{ $statusClasses[$assignment['status']] ?? 'bg-slate-100 text-slate-700' }}">{{ $statusLabels[$assignment['status']] ?? ucfirst($assignment['status']) }}</span></td><td class="p-3 whitespace-nowrap">{{ $assignment['assigned_at']?->format('M j, Y g:i A') ?? '—' }}</td><td class="p-3 whitespace-nowrap">{{ $assignment['acknowledged_at']?->format('M j, Y g:i A') ?? '—' }}</td><td class="p-3 whitespace-nowrap">{{ $assignment['started_at']?->format('M j, Y g:i A') ?? '—' }}</td><td class="p-3 whitespace-nowrap">{{ $assignment['completed_at']?->format('M j, Y g:i A') ?? '—' }}</td><td class="p-3 whitespace-nowrap">{{ $assignment['ended_at']?->format('M j, Y g:i A') ?? '—' }}</td></tr>
                @if($assignment['updates'] || $assignment['history'])
                    <tr><td colspan="7" class="px-3 pb-3"><details><summary class="cursor-pointer text-[10px] font-bold text-indigo-600">View this episode's updates and audit events</summary><div class="grid lg:grid-cols-2 gap-3 mt-2">
                        <div class="rounded-lg bg-slate-50 p-3"><h3 class="text-[10px] uppercase font-extrabold text-slate-500 mb-2">Progress and assistance</h3>@forelse($assignment['updates'] as $update)<div class="border-t border-slate-200 py-2"><p class="text-[10px] font-bold text-slate-600">{{ $update['type'] === 'assistance' ? 'Assistance request' : ucfirst($update['type']) }} · {{ $update['author_name'] ?? 'Former user' }} · {{ $update['created_at']?->format('M j, Y g:i A') }}</p><p class="text-xs text-slate-700 mt-1 whitespace-pre-line">{{ $update['body'] }}</p></div>@empty<p class="text-[11px] text-slate-500">No updates.</p>@endforelse</div>
                        <div class="rounded-lg bg-slate-50 p-3"><h3 class="text-[10px] uppercase font-extrabold text-slate-500 mb-2">Episode audit events</h3>@forelse($assignment['history'] as $event)<div class="border-t border-slate-200 py-2"><p class="text-[10px] font-bold text-slate-600">{{ $event['actor_name'] }} · {{ str_replace('_', ' ', $event['action']) }} · {{ $event['created_at']?->format('M j, Y g:i A') }}</p></div>@empty<p class="text-[11px] text-slate-500">No episode events.</p>@endforelse</div>
                    </div></details></td></tr>
                @endif
            @empty<tr><td colspan="7" class="p-8 text-center text-slate-400">No ended assignment episodes.</td></tr>@endforelse
        </tbody></table></div>
        @foreach($assignmentHistory->whereNotNull('completion_notes') as $assignment)<div class="p-4 border-t border-slate-100"><p class="text-[10px] uppercase font-extrabold text-slate-500">Completion notes · {{ $assignment['employee']['name'] ?? 'Former employee' }}</p><p class="text-xs text-slate-700 mt-1 whitespace-pre-line">{{ $assignment['completion_notes'] }}</p></div>@endforeach
    </section>

    <section class="bg-white rounded-xl border border-slate-200 shadow-sm">
        <div class="p-4 border-b border-slate-100"><h2 class="font-extrabold text-slate-900">Task audit history</h2><p class="text-[11px] text-slate-500 mt-1">Recorded actions and actor snapshots</p></div>
        <ol class="divide-y divide-slate-100">
            @forelse($task['history'] as $event)
                <li class="p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-2"><div><p class="text-xs font-bold text-slate-800">{{ $event['actor_name'] }} · {{ str_replace('_', ' ', $event['action']) }}</p>@if($event['old_values'] || $event['new_values'])<details class="mt-1"><summary class="cursor-pointer text-[10px] text-indigo-600 font-bold">View recorded changes</summary><pre class="mt-2 p-3 rounded-lg bg-slate-50 text-[10px] whitespace-pre-wrap break-all">{{ json_encode(['old' => $event['old_values'], 'new' => $event['new_values']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></details>@endif</div><time class="text-[10px] text-slate-400 whitespace-nowrap">{{ $event['created_at']?->format('M j, Y g:i A') }}</time></li>
            @empty<li class="p-5 text-xs text-slate-500">No task history is available.</li>@endforelse
        </ol>
    </section>
</div>
@endsection
