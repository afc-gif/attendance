@extends('layouts.admin')
@section('title', 'Reporting History')
@section('content')
<div class="space-y-6">
    <div><p class="text-xs font-bold text-indigo-600">{{ $employee->employee_id }}</p><h1 class="text-2xl font-extrabold">{{ $employee->full_name }} — Reporting History</h1></div>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="space-y-3">@forelse($reports as $report)<a href="{{ route('admin.hr.daily-reports.show', $report) }}" class="block rounded-xl border border-slate-200 bg-white p-4 text-xs"><div class="flex justify-between"><strong>{{ $report->report_date->format('M j, Y') }}</strong><span>{{ ucfirst($report->status) }}</span></div><p class="mt-2 text-slate-500">{{ $report->late_at_submission ? 'Submitted late' : 'Submitted on time' }}</p></a>@empty<div class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-xs text-slate-400">No reports.</div>@endforelse{{ $reports->links() }}</div>
        <div class="space-y-3">@forelse($evaluations as $evaluation)<div class="rounded-xl border border-slate-200 bg-white p-4 text-xs"><div class="flex justify-between"><strong>{{ $evaluation->evaluation_date->format('M j, Y') }}</strong><span>{{ $evaluation->evaluator?->name ?? 'Former user' }}</span></div><p class="mt-2 text-slate-500">{{ $evaluation->comments ?: 'No comments' }}</p></div>@empty<div class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-xs text-slate-400">No performance evaluations.</div>@endforelse{{ $evaluations->links() }}</div>
    </div>
</div>
@endsection
