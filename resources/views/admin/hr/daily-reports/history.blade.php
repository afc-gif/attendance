@extends('layouts.admin')

@section('title', 'Reporting History')

@section('content')
@php
    $evaluationFields = [
        'dressing_appearance' => 'Dressing and appearance',
        'professional_conduct' => 'Professional conduct',
        'teamwork' => 'Teamwork',
        'communication' => 'Communication',
        'productivity' => 'Productivity',
        'initiative' => 'Initiative',
        'quality_of_work' => 'Quality of work',
        'punctuality' => 'Punctuality',
        'comments' => 'Comments',
    ];
@endphp
<div class="space-y-6">
    <div><p class="text-xs font-bold text-indigo-600">{{ $employee->employee_id }}</p><h1 class="text-2xl font-extrabold">{{ $employee->full_name }} — Reporting History</h1></div>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="space-y-3">
            @forelse($reports as $report)
                <a href="{{ route('admin.hr.daily-reports.show', $report) }}" class="block rounded-xl border border-slate-200 bg-white p-4 text-xs">
                    <div class="flex justify-between"><strong>{{ $report->report_date->format('M j, Y') }}</strong><span>{{ ucfirst($report->status) }}</span></div>
                    <p class="mt-2 text-slate-500">{{ $report->late_at_submission ? 'Submitted late' : 'Submitted on time' }}</p>
                </a>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-xs text-slate-400">No reports.</div>
            @endforelse
            {{ $reports->links() }}
        </div>

        <div class="space-y-3">
            @forelse($evaluations as $evaluation)
                <div class="rounded-xl border border-slate-200 bg-white p-4 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <strong>{{ $evaluation->evaluation_date->format('M j, Y') }}</strong>
                            <span class="ml-2 text-slate-500">Original evaluator: {{ $evaluation->evaluator?->name ?? 'Former user' }}</span>
                            @if($evaluation->corrections->isNotEmpty())<span class="ml-1 rounded-full bg-amber-100 px-2 py-1 text-[10px] font-bold text-amber-800">Corrected</span>@endif
                        </div>
                        <a href="{{ route('admin.hr.daily-reports.evaluations.correct', ['employee' => $employee, 'evaluation' => $evaluation]) }}" class="rounded-lg border border-indigo-200 px-3 py-2 font-bold text-indigo-700">Correct Evaluation</a>
                    </div>
                    <dl class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach($evaluationFields as $field => $label)
                            <div><dt class="text-slate-500">{{ $label }}</dt><dd class="whitespace-pre-line font-bold text-slate-800">{{ $evaluation->$field ?: ($field === 'comments' ? 'No comments' : 'Not assessed') }}</dd></div>
                        @endforeach
                    </dl>
                    @if($evaluation->corrections->isNotEmpty())
                        <details class="mt-3 border-t border-slate-100 pt-2">
                            <summary class="cursor-pointer font-bold text-indigo-700">Correction history ({{ $evaluation->corrections->count() }})</summary>
                            <div class="mt-2 space-y-2">
                                @foreach($evaluation->corrections as $correction)
                                    <div class="rounded-lg bg-slate-50 p-3">
                                        <p class="font-bold">Corrected by {{ $correction->correcting_user_name }} (user #{{ $correction->correcting_user_id }}) · {{ $correction->corrected_at->format('M j, Y g:i A') }}</p>
                                        <p class="mt-1">Reason: {{ $correction->reason }}</p>
                                        <ul class="mt-1 list-inside list-disc text-slate-600">
                                            @foreach($evaluationFields as $field => $label)
                                                @if(($correction->original_values[$field] ?? null) !== ($correction->updated_values[$field] ?? null))
                                                    <li><strong>{{ $label }}:</strong> {{ $correction->original_values[$field] ?: 'Not assessed' }} → {{ $correction->updated_values[$field] ?: 'Not assessed' }}</li>
                                                @endif
                                            @endforeach
                                        </ul>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-xs text-slate-400">No performance evaluations.</div>
            @endforelse
            {{ $evaluations->links() }}
        </div>
    </div>
</div>
@endsection
