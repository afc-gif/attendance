@extends('layouts.admin')

@section('title', 'Employee Performance Evaluation')

@section('content')
@php
    $categories = [
        'dressing_appearance' => 'Dressing and appearance',
        'professional_conduct' => 'Professional conduct',
        'teamwork' => 'Teamwork',
        'communication' => 'Communication',
        'productivity' => 'Productivity',
        'initiative' => 'Initiative',
        'quality_of_work' => 'Quality of work',
        'punctuality' => 'Punctuality',
    ];
    $ratings = ['Excellent', 'Good', 'Satisfactory', 'Needs Improvement', 'Poor', 'Not Applicable'];
@endphp
<div class="mx-auto max-w-4xl space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-xs font-bold text-indigo-600">Daily Reporting · Performance Evaluation</p>
            <h1 class="mt-1 text-2xl font-extrabold text-slate-900">{{ $employee->full_name }}</h1>
            <p class="mt-1 text-xs text-slate-500">{{ $employee->employee_id }} · {{ $employee->company }}</p>
        </div>
        <a href="{{ route('admin.hr.daily-reports.index', ['date' => $evaluationDate]) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700">Back to register</a>
    </div>

    @if(session('success'))
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
            <ul class="list-inside list-disc space-y-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="rounded-xl border border-slate-200 bg-white p-4 text-xs text-slate-600 sm:p-5">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div><span class="font-bold text-slate-500">Evaluation date</span><p class="mt-1 font-extrabold text-slate-900">{{ \Carbon\Carbon::parse($evaluationDate)->format('l, M j, Y') }}</p></div>
            <div><span class="font-bold text-slate-500">Daily report</span><p class="mt-1 font-extrabold text-slate-900">{{ $report ? 'Submitted · #'.$report->id : 'No report submitted' }}</p></div>
            <div><span class="font-bold text-slate-500">Check-in</span><p class="mt-1 font-extrabold text-slate-900">{{ $attendance?->check_in_at?->format('g:i A') ?? ($employee->user_id ? 'No check-in' : 'No linked attendance account') }}</p></div>
        </div>
    </div>

    @if($evaluation)
        <section class="rounded-xl border border-amber-200 bg-amber-50 p-4 sm:p-5">
            <h2 class="text-sm font-extrabold text-amber-950">Evaluation already recorded</h2>
            <p class="mt-1 text-xs leading-relaxed text-amber-900">This employee already has an evaluation for this date. The existing record is shown below and cannot be submitted again, preserving its history and evaluator attribution.</p>
            <p class="mt-2 text-[11px] text-amber-800">Recorded by {{ $evaluation->evaluator?->name ?? 'Former user' }} · {{ $evaluation->evaluated_at?->format('M j, Y g:i A') }}</p>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @foreach($categories as $field => $label)
                    <div class="border-b border-slate-100 pb-3"><dt class="text-xs font-bold text-slate-500">{{ $label }}</dt><dd class="mt-1 text-sm font-extrabold text-slate-900">{{ $evaluation->$field ?: 'Not assessed' }}</dd></div>
                @endforeach
                <div class="sm:col-span-2"><dt class="text-xs font-bold text-slate-500">Comments</dt><dd class="mt-1 whitespace-pre-line text-sm text-slate-800">{{ $evaluation->comments ?: 'No comments' }}</dd></div>
            </dl>
            <a href="{{ route('admin.hr.daily-reports.evaluations.correct', ['employee' => $employee, 'evaluation' => $evaluation]) }}" class="mt-4 inline-flex rounded-lg bg-indigo-600 px-4 py-2.5 text-xs font-bold text-white">Correct Evaluation</a>
        </section>
    @else
        <form method="POST" action="{{ route('admin.hr.daily-reports.evaluate', $employee) }}" class="space-y-5 rounded-xl border border-slate-200 bg-white p-4 sm:p-6">
            @csrf
            <input type="hidden" name="evaluation_date" value="{{ $evaluationDate }}">
            @if($report)<input type="hidden" name="daily_report_id" value="{{ $report->id }}">@endif
            <div>
                <h2 class="text-base font-extrabold text-slate-900">Daily performance evaluation</h2>
                <p class="mt-1 text-xs text-slate-500">Ratings are optional. Leave a category unassessed when you do not have enough information.</p>
            </div>
            @if($punctualitySuggestion)
                <div class="rounded-lg border border-indigo-100 bg-indigo-50 p-3 text-xs text-indigo-900">Punctuality suggestion from the recorded check-in: <strong>{{ $punctualitySuggestion }}</strong>. You can change or clear this selection.</div>
            @else
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">No check-in was recorded for this date. Punctuality is left unassessed.</div>
            @endif
            <label class="block text-xs font-bold text-slate-700">Evaluation date
                <input type="date" name="evaluation_date_display" value="{{ $evaluationDate }}" readonly class="mt-1 w-full rounded-lg border-slate-300 bg-slate-50 text-sm">
            </label>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @foreach($categories as $field => $label)
                    <label class="block text-xs font-bold text-slate-700">{{ $label }}
                        <select name="{{ $field }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <option value="" @selected(old($field, $field === 'punctuality' ? $punctualitySuggestion : null) === null || old($field, $field === 'punctuality' ? $punctualitySuggestion : null) === '')>Not assessed</option>
                            @foreach($ratings as $rating)
                                <option value="{{ $rating }}" @selected(old($field, $field === 'punctuality' ? $punctualitySuggestion : null) === $rating)>{{ $rating }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
            <label class="block text-xs font-bold text-slate-700">Optional comments
                <textarea name="comments" maxlength="5000" rows="4" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Add relevant observations">{{ old('comments') }}</textarea>
            </label>
            <button class="w-full rounded-lg bg-indigo-600 px-4 py-3 text-sm font-bold text-white hover:bg-indigo-700 sm:w-auto">Save evaluation</button>
        </form>
    @endif

    <a href="{{ route('admin.hr.daily-reports.history', $employee) }}" class="inline-block text-xs font-bold text-indigo-700 hover:underline">View employee reporting and evaluation history →</a>
</div>
@endsection
