@extends('layouts.admin')

@section('title', 'Correct Performance Evaluation')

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
            <p class="text-xs font-bold text-indigo-600">Daily Reporting · Audited Correction</p>
            <h1 class="mt-1 text-2xl font-extrabold text-slate-900">{{ $employee->full_name }}</h1>
            <p class="mt-1 text-xs text-slate-500">{{ $employee->employee_id }} · Evaluation {{ $evaluation->evaluation_date->format('M j, Y') }}</p>
        </div>
        <a href="{{ route('admin.hr.daily-reports.history', $employee) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700">Back to history</a>
    </div>

    @if(session('success'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-semibold text-emerald-800">{{ session('success') }}</div>@endif
    @if($errors->any())<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800"><ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
        <h2 class="text-sm font-extrabold text-slate-900">Current evaluation record</h2>
        <dl class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div><dt class="text-xs font-bold text-slate-500">Employee</dt><dd class="mt-1 text-sm font-bold">{{ $employee->full_name }} · {{ $employee->employee_id }}</dd></div>
            <div><dt class="text-xs font-bold text-slate-500">Evaluation date</dt><dd class="mt-1 text-sm font-bold">{{ $evaluation->evaluation_date->format('M j, Y') }}</dd></div>
            <div><dt class="text-xs font-bold text-slate-500">Original evaluator</dt><dd class="mt-1 text-sm font-bold">{{ $evaluation->evaluator?->name ?? 'Former user' }}</dd></div>
        </dl>
        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
            @foreach($categories as $field => $label)
                <div class="rounded-lg bg-slate-50 p-3"><p class="text-xs font-bold text-slate-500">{{ $label }}</p><p class="mt-1 text-sm font-extrabold text-slate-900">{{ $evaluation->$field ?: 'Not assessed' }}</p></div>
            @endforeach
            <div class="rounded-lg bg-slate-50 p-3 sm:col-span-2"><p class="text-xs font-bold text-slate-500">Comments</p><p class="mt-1 whitespace-pre-line text-sm text-slate-900">{{ $evaluation->comments ?: 'No comments' }}</p></div>
        </div>
    </section>

    <form method="POST" action="{{ route('admin.hr.daily-reports.evaluations.correct.update', ['employee' => $employee, 'evaluation' => $evaluation]) }}" class="space-y-4 rounded-xl border border-indigo-200 bg-white p-4 sm:p-5">
        @csrf
        <div><h2 class="text-sm font-extrabold text-slate-900">Correct evaluation</h2><p class="mt-1 text-xs text-slate-500">Only the fields submitted here change. Leave unchanged categories as displayed; select “Not assessed” to clear a rating.</p></div>
        <label class="block text-xs font-bold text-slate-700">Correction reason <span class="text-rose-600">required</span>
            <textarea name="reason" required maxlength="2000" rows="3" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Explain why this evaluation needs correction">{{ old('reason') }}</textarea>
        </label>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            @foreach($categories as $field => $label)
                @php($selectedValue = old($field, $evaluation->$field))
                <label class="block text-xs font-bold text-slate-700">{{ $label }}
                    <select name="{{ $field }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <option value="" @selected($selectedValue === null || $selectedValue === '')>Not assessed</option>
                        @foreach($ratings as $rating)<option value="{{ $rating }}" @selected($selectedValue === $rating)>{{ $rating }}</option>@endforeach
                    </select>
                </label>
            @endforeach
        </div>
        <label class="block text-xs font-bold text-slate-700">Comments
            <textarea name="comments" maxlength="5000" rows="4" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Corrected comments">{{ old('comments', $evaluation->comments) }}</textarea>
        </label>
        <button class="w-full rounded-lg bg-indigo-600 px-4 py-3 text-sm font-bold text-white hover:bg-indigo-700 sm:w-auto">Save audited correction</button>
    </form>

    @if($evaluation->corrections->isNotEmpty())
        <details class="rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            <summary class="cursor-pointer text-sm font-extrabold text-slate-900">Previous correction history ({{ $evaluation->corrections->count() }})</summary>
            <div class="mt-3 space-y-3">
                @foreach($evaluation->corrections as $correction)
                    <div class="rounded-lg border border-slate-100 bg-slate-50 p-3 text-xs">
                        <p class="font-bold text-slate-900">{{ $correction->correcting_user_name }} · {{ $correction->corrected_at->format('M j, Y g:i A') }}</p>
                        <p class="mt-1 text-slate-700">Reason: {{ $correction->reason }}</p>
                        <ul class="mt-2 space-y-1 text-slate-600">
                            @foreach($categories as $field => $label)
                                @if(($correction->original_values[$field] ?? null) !== ($correction->updated_values[$field] ?? null))
                                    <li><strong>{{ $label }}:</strong> {{ $correction->original_values[$field] ?: 'Not assessed' }} → {{ $correction->updated_values[$field] ?: 'Not assessed' }}</li>
                                @endif
                            @endforeach
                            @if(($correction->original_values['comments'] ?? null) !== ($correction->updated_values['comments'] ?? null))
                                <li><strong>Comments:</strong> {{ $correction->original_values['comments'] ?: 'None' }} → {{ $correction->updated_values['comments'] ?: 'None' }}</li>
                            @endif
                        </ul>
                    </div>
                @endforeach
            </div>
        </details>
    @endif
</div>
@endsection
