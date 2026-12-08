@extends('layouts.app')
@section('title', 'My Tasks')
@section('content')
@php
    $statusLabels = ['pending' => 'Pending', 'acknowledged' => 'Acknowledged', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    $statusClasses = ['pending' => 'bg-amber-100 text-amber-800', 'acknowledged' => 'bg-sky-100 text-sky-800', 'in_progress' => 'bg-indigo-100 text-indigo-800', 'completed' => 'bg-emerald-100 text-emerald-800', 'cancelled' => 'bg-slate-200 text-slate-700'];
    $priorityClasses = ['low' => 'bg-slate-100 text-slate-700', 'normal' => 'bg-blue-100 text-blue-700', 'high' => 'bg-orange-100 text-orange-800', 'urgent' => 'bg-rose-100 text-rose-800'];
@endphp
<div class="space-y-4">
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-5">
        <p class="text-[10px] uppercase tracking-widest font-extrabold text-indigo-600">Employee Task Management</p>
        <h1 class="mt-1 text-xl font-black text-slate-900">My Tasks</h1>
        <p class="mt-1 text-xs text-slate-500">Review your assigned work and keep each task's progress up to date.</p>
    </div>

    <section aria-label="My assignment summary" class="grid grid-cols-2 gap-2.5">
        @foreach([['Pending', 'pending', 'amber'], ['Acknowledged', 'acknowledged', 'sky'], ['In progress', 'in_progress', 'indigo'], ['Completed', 'completed', 'emerald']] as [$label, $key, $color])
            <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm"><p class="text-[10px] uppercase tracking-wide font-extrabold text-slate-500">{{ $label }}</p><p class="text-2xl font-black text-{{ $color }}-700 mt-1">{{ number_format($summary[$key]) }}</p></div>
        @endforeach
    </section>

    <div class="flex items-center justify-between px-1"><h2 class="text-sm font-extrabold text-slate-900">Assignments</h2><span class="text-[10px] text-slate-400">{{ $assignments->total() }} total episodes</span></div>
    <div class="space-y-3">
        @forelse($assignments as $assignment)
            @php
                $status = $assignment['status'];
                $taskCancelled = !empty($assignment['task']['cancelled_at']);
                $overdue = $assignment['is_overdue'] && !$taskCancelled;
            @endphp
            <article class="bg-white rounded-2xl border {{ $overdue ? 'border-rose-200' : 'border-slate-200' }} p-4 shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><a href="{{ route('staff.my-tasks.show', $assignment['id']) }}" class="font-black text-sm text-slate-900 hover:text-indigo-700">{{ $assignment['task']['title'] ?? 'Task unavailable' }}</a><p class="text-[10px] text-slate-500 mt-1">Assigned {{ $assignment['assigned_at']?->format('M j, Y') ?? '—' }}</p></div>
                    <span class="shrink-0 rounded-full px-2.5 py-1 text-[10px] font-black {{ $statusClasses[$status] ?? 'bg-slate-100 text-slate-700' }}">{{ $statusLabels[$status] ?? ucfirst($status) }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-2 mt-3"><span class="rounded-full px-2.5 py-1 text-[10px] font-black uppercase {{ $priorityClasses[$assignment['task']['priority'] ?? ''] ?? 'bg-slate-100 text-slate-700' }}">{{ $assignment['task']['priority'] ?? 'Priority unavailable' }}</span>
                    @if($taskCancelled)<span class="rounded-full px-2.5 py-1 text-[10px] font-black bg-slate-200 text-slate-700">Task cancelled</span>@elseif($overdue)<span class="rounded-full px-2.5 py-1 text-[10px] font-black bg-rose-100 text-rose-800">Overdue</span>@endif
                    @if($assignment['ended_at'])<span class="text-[10px] font-bold text-slate-400">Assignment episode ended</span>@endif
                </div>
                <p class="mt-3 text-xs text-slate-600 line-clamp-3 whitespace-pre-line">{{ $assignment['task']['description'] ?? 'This task is no longer available.' }}</p>
                <div class="mt-3 flex items-center justify-between gap-3 border-t border-slate-100 pt-3"><span class="text-[10px] text-slate-500">Due {{ $assignment['task']['due_at']?->format('M j, Y g:i A') ?? 'No deadline' }}</span><a href="{{ route('staff.my-tasks.show', $assignment['id']) }}" class="text-xs font-extrabold text-indigo-600">View task <span aria-hidden="true">→</span></a></div>
            </article>
        @empty
            <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-8 text-center"><p class="text-sm font-extrabold text-slate-700">No tasks assigned</p><p class="mt-1 text-xs text-slate-500">New assignments will appear here.</p></div>
        @endforelse
    </div>
    <div class="pb-3">{{ $assignments->links() }}</div>
</div>
@endsection
