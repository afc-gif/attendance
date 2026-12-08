@extends('layouts.app')
@section('title', $assignment['task']['title'] ?? 'Task details')
@section('content')
@php
    $task = $assignment['task'];
    $status = $assignment['status'];
    $statusLabels = ['pending' => 'Pending', 'acknowledged' => 'Acknowledged', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    $statusClasses = ['pending' => 'bg-amber-100 text-amber-800', 'acknowledged' => 'bg-sky-100 text-sky-800', 'in_progress' => 'bg-indigo-100 text-indigo-800', 'completed' => 'bg-emerald-100 text-emerald-800', 'cancelled' => 'bg-slate-200 text-slate-700'];
    $priorityClasses = ['low' => 'bg-slate-100 text-slate-700', 'normal' => 'bg-blue-100 text-blue-700', 'high' => 'bg-orange-100 text-orange-800', 'urgent' => 'bg-rose-100 text-rose-800'];
    $taskCancelled = $task['cancelled_at'] !== null;
    $assignmentOpen = $assignment['ended_at'] === null && ! $taskCancelled && ! in_array($status, ['completed', 'cancelled'], true);
    $overdue = $assignment['is_overdue'] && ! $taskCancelled;
@endphp
<div class="space-y-4">
    <a href="{{ route('staff.my-tasks.index') }}" class="inline-flex items-center gap-1 text-xs font-extrabold text-indigo-600">← My Tasks</a>

    <article class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-5 {{ $overdue ? 'bg-rose-50' : 'bg-slate-50' }} border-b border-slate-100">
            <div class="flex flex-wrap items-center gap-2"><span class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $statusClasses[$status] ?? 'bg-slate-100 text-slate-700' }}">{{ $statusLabels[$status] ?? ucfirst($status) }}</span><span class="rounded-full px-2.5 py-1 text-[10px] font-black uppercase {{ $priorityClasses[$task['priority']] ?? 'bg-slate-100 text-slate-700' }}">{{ $task['priority'] }} priority</span>@if($taskCancelled)<span class="rounded-full px-2.5 py-1 text-[10px] font-black bg-slate-200 text-slate-700">Task cancelled</span>@elseif($overdue)<span class="rounded-full px-2.5 py-1 text-[10px] font-black bg-rose-100 text-rose-800">Overdue</span>@endif</div>
            <h1 class="mt-3 text-xl font-black text-slate-900">{{ $task['title'] }}</h1>
            <p class="mt-2 text-xs text-slate-500">Created by {{ $task['creator_name'] ?? 'Former user' }} · Assigned {{ $assignment['assigned_at']?->format('M j, Y g:i A') ?? '—' }}</p>
        </div>
        <div class="p-5 space-y-4">
            <div><h2 class="text-[10px] uppercase tracking-widest font-extrabold text-slate-400">Task description</h2><p class="mt-2 text-sm leading-relaxed text-slate-700 whitespace-pre-line">{{ $task['description'] }}</p></div>
            <div class="grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 text-xs"><div><span class="text-[10px] uppercase font-extrabold text-slate-400">Due date</span><p class="mt-1 font-bold text-slate-800">{{ $task['due_at']?->format('M j, Y g:i A') ?? 'No deadline' }}</p></div><div><span class="text-[10px] uppercase font-extrabold text-slate-400">Assigned by</span><p class="mt-1 font-bold text-slate-800">{{ $assignment['assigned_by_name'] ?? 'Former user' }}</p></div>
                <div><span class="text-[10px] uppercase font-extrabold text-slate-400">Acknowledged</span><p class="mt-1 font-bold text-slate-800">{{ $assignment['acknowledged_at']?->format('M j, Y g:i A') ?? '—' }}</p></div><div><span class="text-[10px] uppercase font-extrabold text-slate-400">Started</span><p class="mt-1 font-bold text-slate-800">{{ $assignment['started_at']?->format('M j, Y g:i A') ?? '—' }}</p></div>
                @if($assignment['completed_at'])<div class="col-span-2"><span class="text-[10px] uppercase font-extrabold text-slate-400">Completed</span><p class="mt-1 font-bold text-slate-800">{{ $assignment['completed_at']->format('M j, Y g:i A') }}</p></div>@endif
            </div>
            @if($assignment['completion_notes'])<div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-100"><h2 class="text-[10px] uppercase font-extrabold text-emerald-800">Completion notes</h2><p class="mt-1 text-xs text-emerald-950 whitespace-pre-line">{{ $assignment['completion_notes'] }}</p></div>@endif
            @if($assignment['ended_at'])<p class="text-[11px] text-slate-500 border-t border-slate-100 pt-3">This assignment episode ended {{ $assignment['ended_at']->format('M j, Y g:i A') }}. Its history is read-only.</p>@endif
        </div>
    </article>

    @if($assignmentOpen)
        <section aria-label="Task actions" class="space-y-3">
            @if($status === 'pending')
                <form method="POST" action="{{ route('staff.my-tasks.acknowledge', $assignment['id']) }}">@csrf<button class="btn-touch w-full rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white font-black text-sm shadow-md">Acknowledge task</button></form>
            @elseif($status === 'acknowledged')
                <form method="POST" action="{{ route('staff.my-tasks.start', $assignment['id']) }}">@csrf<button class="btn-touch w-full rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white font-black text-sm shadow-md">Start task</button></form>
            @endif

            @if($status === 'in_progress')
                <form method="POST" action="{{ route('staff.my-tasks.updates.store', $assignment['id']) }}" class="bg-white rounded-2xl border border-slate-200 p-4 space-y-3">@csrf<input type="hidden" name="type" value="progress"><div><label for="progress-body" class="block text-xs font-extrabold text-slate-800">Progress update</label><p class="text-[10px] text-slate-500 mt-0.5">Share a brief update on your work.</p></div><textarea id="progress-body" name="body" rows="3" maxlength="10000" required class="w-full rounded-xl border border-slate-300 p-3 text-xs focus:ring-2 focus:ring-indigo-200" placeholder="What have you completed so far?">{{ old('type') === 'progress' ? old('body') : '' }}</textarea><button class="btn-touch w-full rounded-xl bg-slate-900 text-white font-extrabold text-xs">Submit progress update</button></form>
            @endif

            <form method="POST" action="{{ route('staff.my-tasks.updates.store', $assignment['id']) }}" class="bg-white rounded-2xl border border-amber-200 p-4 space-y-3">@csrf<input type="hidden" name="type" value="assistance"><div><label for="assistance-body" class="block text-xs font-extrabold text-slate-800">Request assistance</label><p class="text-[10px] text-slate-500 mt-0.5">Describe what help you need.</p></div><textarea id="assistance-body" name="body" rows="3" maxlength="10000" required class="w-full rounded-xl border border-slate-300 p-3 text-xs focus:ring-2 focus:ring-amber-200" placeholder="Explain what is blocking you">{{ old('type') === 'assistance' ? old('body') : '' }}</textarea><button class="btn-touch w-full rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-extrabold text-xs">Send assistance request</button></form>

            @if($status === 'in_progress')
                <form method="POST" action="{{ route('staff.my-tasks.complete', $assignment['id']) }}" class="bg-white rounded-2xl border border-emerald-200 p-4 space-y-3">@csrf<div><label for="completion-notes" class="block text-xs font-extrabold text-slate-800">Submit completion</label><p class="text-[10px] text-slate-500 mt-0.5">Completion notes are required and become part of the task history.</p></div><textarea id="completion-notes" name="completion_notes" rows="4" maxlength="10000" required class="w-full rounded-xl border border-slate-300 p-3 text-xs focus:ring-2 focus:ring-emerald-200" placeholder="Summarize the completed work">{{ old('completion_notes') }}</textarea><button class="btn-touch w-full rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs" onclick="return confirm('Submit these completion notes? The assignment cannot be reopened by staff.');">Submit completion</button></form>
            @endif
        </section>
    @endif

    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-100"><h2 class="text-sm font-extrabold text-slate-900">Your assignment history</h2><p class="text-[10px] text-slate-500 mt-1">Previous assignment episodes for this task, with their updates and status events.</p></div>
        <div class="divide-y divide-slate-100">
            @foreach($episodes as $episode)
                <article class="p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2"><div><p class="text-xs font-black text-slate-800">Episode assigned {{ $episode['assigned_at']?->format('M j, Y g:i A') ?? '—' }}</p><p class="text-[10px] text-slate-500 mt-1">Acknowledged {{ $episode['acknowledged_at']?->format('M j, Y g:i A') ?? '—' }} · Started {{ $episode['started_at']?->format('M j, Y g:i A') ?? '—' }} · Completed {{ $episode['completed_at']?->format('M j, Y g:i A') ?? '—' }}</p></div><span class="rounded-full px-2.5 py-1 text-[10px] font-black {{ $statusClasses[$episode['status']] ?? 'bg-slate-100 text-slate-700' }}">{{ $statusLabels[$episode['status']] ?? ucfirst($episode['status']) }}</span></div>
                    @if($episode['ended_at'])<p class="text-[10px] text-slate-400 mt-2">Episode ended {{ $episode['ended_at']->format('M j, Y g:i A') }}</p>@endif
                    @if($episode['updates'])<div class="mt-3 space-y-2">@foreach($episode['updates'] as $update)<div class="rounded-xl {{ $update['type'] === 'assistance' ? 'bg-amber-50' : ($update['type'] === 'completion' ? 'bg-emerald-50' : 'bg-slate-50') }} p-3"><div class="flex justify-between gap-2"><span class="text-[10px] font-extrabold uppercase text-slate-500">{{ $update['type'] === 'assistance' ? 'Assistance request' : ucfirst($update['type']) }} · {{ $update['author_name'] ?? 'Former user' }}</span><time class="text-[10px] text-slate-400">{{ $update['created_at']?->format('M j, Y g:i A') }}</time></div><p class="mt-1 text-xs text-slate-700 whitespace-pre-line">{{ $update['body'] }}</p></div>@endforeach</div>@endif
                    @if($episode['history'])<details class="mt-3"><summary class="cursor-pointer text-[10px] font-bold text-indigo-600">View status and audit events</summary><ul class="mt-2 space-y-1">@foreach($episode['history'] as $event)<li class="text-[10px] text-slate-500">{{ $event['created_at']?->format('M j, Y g:i A') }} · {{ $event['actor_name'] }} · {{ str_replace('_', ' ', $event['action']) }}</li>@endforeach</ul></details>@endif
                </article>
            @endforeach
        </div>
    </section>
</div>
@endsection
