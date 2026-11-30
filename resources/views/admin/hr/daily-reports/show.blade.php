@extends('layouts.admin')
@section('title', 'Daily Report')
@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between gap-3">
        <div><p class="text-xs font-bold text-indigo-600">{{ $report->employee->employee_id }} · {{ $report->report_date->format('M j, Y') }}</p><h1 class="text-2xl font-extrabold">{{ $report->employee->full_name }}</h1><p class="mt-1 text-xs font-bold {{ $reportLate ? 'text-amber-700' : 'text-emerald-700' }}">{{ $reportLate ? 'Submitted late' : 'Submitted on time' }}</p></div>
        <a href="{{ route('admin.hr.daily-reports.history', $report->employee) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-bold">Employee history</a>
    </div>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-4">
            <div class="rounded-xl border border-slate-200 bg-white p-5 text-xs space-y-4">
                @foreach(['work_completed'=>'Work completed','progress'=>'Progress','outstanding_work'=>'Outstanding work','challenges'=>'Challenges','support_required'=>'Support required','next_day_plans'=>'Next-day plans','additional_notes'=>'Additional notes'] as $field=>$label)
                    <div><p class="font-extrabold text-slate-800">{{ $label }}</p><p class="mt-1 whitespace-pre-line text-slate-600">{{ $report->$field ?: '—' }}</p></div>
                @endforeach
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-sm font-extrabold">Tasks</h2>
                @forelse($report->tasks as $task)<div class="mt-3 border-t border-slate-100 pt-3 text-xs"><div class="flex justify-between"><strong>{{ $task->task_description }}</strong><span>{{ ucfirst(str_replace('_',' ', $task->status)) }}</span></div>@if($task->progress_details)<p class="mt-1 text-slate-500">{{ $task->progress_details }}</p>@endif</div>@empty<p class="mt-3 text-xs text-slate-400">No individual tasks recorded.</p>@endforelse
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-sm font-extrabold">Review history</h2>
                @forelse($report->reviews as $review)<div class="mt-3 border-t border-slate-100 pt-3 text-xs"><div class="flex justify-between"><strong>{{ ucfirst($review->decision) }}</strong><span>{{ $review->reviewed_at->format('M j, Y g:i A') }}</span></div><p class="mt-1 text-slate-500">{{ $review->reviewer?->name ?? 'Former user' }} · {{ $review->comments ?: 'No comments' }}</p></div>@empty<p class="mt-3 text-xs text-slate-400">No reviews recorded.</p>@endforelse
            </div>
        </div>
        <div class="space-y-4">
            <form method="POST" action="{{ route('admin.hr.daily-reports.review', $report) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">@csrf
                <h2 class="text-sm font-extrabold">HR review</h2>
                <label class="block text-xs font-bold">Decision<select name="decision" required class="mt-1 w-full rounded-lg border-slate-300"><option value="approved">Approve</option><option value="returned">Return for correction</option></select></label>
                <label class="block text-xs font-bold">Comments<textarea name="comments" maxlength="5000" rows="4" class="mt-1 w-full rounded-lg border-slate-300"></textarea></label>
                <button class="w-full rounded-lg bg-indigo-600 px-3 py-2.5 text-xs font-bold text-white">Save review</button>
            </form>
            <form method="POST" action="{{ route('admin.hr.daily-reports.evaluate', $report->employee) }}" class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">@csrf
                <h2 class="text-sm font-extrabold">Separate performance evaluation</h2>
                <input type="hidden" name="evaluation_date" value="{{ $report->report_date->toDateString() }}"><input type="hidden" name="daily_report_id" value="{{ $report->id }}">
                @foreach(['dressing_appearance'=>'Dressing and appearance','professional_conduct'=>'Professional conduct','teamwork'=>'Teamwork','communication'=>'Communication','productivity'=>'Productivity','initiative'=>'Initiative','quality_of_work'=>'Quality of work','punctuality'=>'Punctuality'] as $field=>$label)
                    <label class="block text-xs font-bold">{{ $label }}<select name="{{ $field }}" class="mt-1 w-full rounded-lg border-slate-300"><option value="">Not assessed</option>@foreach(['Excellent','Good','Satisfactory','Needs Improvement','Poor','Not Applicable'] as $value)<option value="{{ $value }}">{{ $value }}</option>@endforeach</select></label>
                @endforeach
                <label class="block text-xs font-bold">Comments<textarea name="comments" maxlength="5000" rows="3" class="mt-1 w-full rounded-lg border-slate-300"></textarea></label>
                <button class="w-full rounded-lg bg-slate-900 px-3 py-2.5 text-xs font-bold text-white">Save evaluation</button>
            </form>
        </div>
    </div>
</div>
@endsection
