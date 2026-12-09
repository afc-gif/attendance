<section class="space-y-5">
    <div class="flex flex-col gap-1 border-b border-slate-200 pb-3 sm:flex-row sm:items-end sm:justify-between">
        <div><h2 class="text-lg font-black text-slate-900">Employee period history</h2><p class="mt-1 text-xs text-slate-500">Personal record details for the selected company and reporting period.</p></div>
        <span class="text-[10px] font-bold uppercase tracking-wide text-slate-400">{{ ucfirst($periodType) }} trends · {{ $data['period']['start_date'] }} – {{ $data['period']['end_date'] }}</span>
    </div>

    <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex items-end justify-between gap-3"><div><h3 class="text-sm font-black text-slate-900">Daily reporting history</h3><p class="mt-1 text-[11px] text-slate-500">Stored report status and original submission metadata.</p></div><span class="text-xs font-black text-indigo-700">@if($data['daily_reporting']['eligible_employee_days'] > 0){{ number_format($data['daily_reporting']['compliance_percentage'], 2) }}%@else N/A @endif</span></div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[480px] text-left text-xs">
                    <thead><tr class="border-b border-slate-200 text-[10px] uppercase tracking-wide text-slate-400"><th class="py-2 pr-3">Date</th><th class="py-2 pr-3">Report</th><th class="py-2 pr-3">Submitted</th><th class="py-2">Timing</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($data['daily_reporting']['trend'] as $day)
                            @php
                                $report = collect($data['daily_reporting']['employee_history'])->firstWhere('report_date', $day['date']);
                            @endphp
                            @if($day['eligible_employee_days'] > 0)
                                <tr><td class="py-2.5 pr-3 font-semibold text-slate-700">{{ \Carbon\Carbon::parse($day['date'])->format('D, M j') }}</td><td class="py-2.5 pr-3">@if($report)<span class="rounded-full bg-indigo-50 px-2 py-1 text-[10px] font-bold text-indigo-700">{{ ucfirst($report['status']) }}</span>@else<span class="text-slate-400">Not submitted</span>@endif</td><td class="py-2.5 pr-3 text-slate-500">{{ $report && $report['submitted_at'] ? $report['submitted_at']->format('M j, g:i A') : '—' }}</td><td class="py-2.5">@if($report){{ $report['submitted_late'] ? 'Late' : 'On time' }}@else—@endif</td></tr>
                            @endif
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-slate-400">No eligible reporting days in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>

        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex items-end justify-between gap-3"><div><h3 class="text-sm font-black text-slate-900">Attendance and punctuality history</h3><p class="mt-1 text-[11px] text-slate-500">Expected days follow configured weekdays, employment dates, profile off-days and current HR exceptions.</p></div><span class="text-xs font-black text-sky-700">@if(($data['attendance']['present_days'] + $data['attendance']['late_days']) > 0){{ number_format($data['attendance']['punctuality_percentage'], 2) }}%@else N/A @endif</span></div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[440px] text-left text-xs">
                    <thead><tr class="border-b border-slate-200 text-[10px] uppercase tracking-wide text-slate-400"><th class="py-2 pr-3">Date</th><th class="py-2 pr-3">Schedule</th><th class="py-2 pr-3">Record</th><th class="py-2">Check-in</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($data['attendance']['trend'] as $index => $day)
                            @if($day['scheduled_employee_days'] > 0)
                                @php
                                    $record = collect($data['attendance']['employee_history'])->firstWhere('attendance_date', $day['date']);
                                @endphp
                                <tr><td class="py-2.5 pr-3 font-semibold text-slate-700">{{ \Carbon\Carbon::parse($day['date'])->format('D, M j') }}</td><td class="py-2.5 pr-3 text-slate-500">Scheduled</td><td class="py-2.5 pr-3">@if($record){{ ucfirst(str_replace('_', ' ', $record['status'])) }}@else<span class="text-amber-700">Missing</span>@endif</td><td class="py-2.5 text-slate-500">{{ $record && $record['check_in_at'] ? $record['check_in_at']->format('g:i A') : '—' }}</td></tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-[10px] text-slate-500">{{ $data['attendance']['confirmed_absence_days'] }} explicit absent records · {{ $data['attendance']['missing_attendance_records'] }} missing scheduled records.</p>
        </article>
    </div>

    <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <div><h3 class="text-sm font-black text-slate-900">Task assignment and progress history</h3><p class="mt-1 text-[11px] text-slate-500">Each row represents an assignment episode. Reassignments remain visible as separate history.</p></div>
        <div class="mt-4 space-y-3">
            @forelse($data['tasks']['employee_history'] as $episode)
                <details class="group rounded-xl border border-slate-200 bg-slate-50 p-3 sm:p-4" @if($loop->first) open @endif>
                    <summary class="flex cursor-pointer list-none flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0"><span class="text-[10px] font-bold uppercase tracking-wide text-slate-400">Episode #{{ $episode['assignment_id'] }}</span><h4 class="mt-0.5 break-words text-sm font-extrabold text-slate-900">{{ $episode['task_title'] ?? 'Task record unavailable' }}</h4><p class="mt-1 text-[10px] text-slate-500">Assigned {{ $episode['assigned_at']?->format('M j, Y g:i A') ?? 'date unavailable' }} · {{ ucfirst(str_replace('_', ' ', $episode['priority'] ?? 'normal')) }}</p></div>
                        <span class="self-start rounded-full bg-white px-2.5 py-1 text-[10px] font-extrabold text-slate-700 ring-1 ring-slate-200">{{ ucfirst(str_replace('_', ' ', $episode['status'])) }}</span>
                    </summary>
                    <div class="mt-4 grid grid-cols-1 gap-4 border-t border-slate-200 pt-4 md:grid-cols-2">
                        <div>
                            <h5 class="text-[10px] font-extrabold uppercase tracking-wide text-slate-500">Milestones</h5>
                            <dl class="mt-2 space-y-1.5 text-xs">
                                <div class="flex justify-between gap-3"><dt class="text-slate-500">Acknowledged</dt><dd class="text-right font-semibold text-slate-700">{{ $episode['acknowledged_at']?->format('M j, Y g:i A') ?? '—' }}</dd></div>
                                <div class="flex justify-between gap-3"><dt class="text-slate-500">Started</dt><dd class="text-right font-semibold text-slate-700">{{ $episode['started_at']?->format('M j, Y g:i A') ?? '—' }}</dd></div>
                                <div class="flex justify-between gap-3"><dt class="text-slate-500">Completed</dt><dd class="text-right font-semibold text-slate-700">{{ $episode['completed_at']?->format('M j, Y g:i A') ?? '—' }}</dd></div>
                                <div class="flex justify-between gap-3"><dt class="text-slate-500">Episode ended</dt><dd class="text-right font-semibold text-slate-700">{{ $episode['ended_at']?->format('M j, Y g:i A') ?? '—' }}</dd></div>
                            </dl>
                            @if($episode['completion_notes'])<div class="mt-3 rounded-lg border border-emerald-100 bg-emerald-50 p-3"><h5 class="text-[10px] font-extrabold uppercase text-emerald-800">Completion notes</h5><p class="mt-1 whitespace-pre-line text-xs leading-5 text-emerald-950">{{ $episode['completion_notes'] }}</p></div>@endif
                        </div>
                        <div>
                            <h5 class="text-[10px] font-extrabold uppercase tracking-wide text-slate-500">Progress and assistance updates</h5>
                            <div class="mt-2 space-y-2">
                                @forelse($episode['updates'] as $update)
                                    <div class="rounded-lg border border-slate-200 bg-white p-2.5"><div class="flex justify-between gap-2"><span class="text-[10px] font-extrabold uppercase text-indigo-700">{{ ucfirst($update['type']) }}</span><time class="text-[10px] text-slate-400">{{ $update['created_at']?->format('M j, Y g:i A') }}</time></div><p class="mt-1 whitespace-pre-line text-xs leading-5 text-slate-700">{{ $update['body'] }}</p></div>
                                @empty
                                    <p class="rounded-lg bg-white p-3 text-xs text-slate-400">No progress or assistance updates recorded.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                    @if(count($episode['history']))
                        <div class="mt-4 border-t border-slate-200 pt-3"><h5 class="text-[10px] font-extrabold uppercase tracking-wide text-slate-500">Assignment audit</h5><ul class="mt-2 space-y-1 text-[10px] text-slate-600">@foreach($episode['history'] as $entry)<li>{{ ucfirst(str_replace('_', ' ', $entry['action'])) }} · {{ $entry['actor_name'] }} · {{ $entry['created_at']?->format('M j, Y g:i A') }}</li>@endforeach</ul></div>
                    @endif
                </details>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-xs text-slate-400">No task assignment history is available for this period.</div>
            @endforelse
        </div>
    </article>

    <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <div><h3 class="text-sm font-black text-slate-900">Performance evaluation history</h3><p class="mt-1 text-[11px] text-slate-500">Evaluation categories and evaluator comments are shown only in this authorized individual view.</p></div>
        <div class="mt-4 space-y-3">
            @forelse($data['performance']['employee_history'] as $evaluation)
                <article class="rounded-xl border border-slate-200 bg-slate-50 p-3 sm:p-4">
                    <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between"><h4 class="text-xs font-extrabold text-slate-800">Evaluation · {{ $evaluation['evaluation_date']->format('M j, Y') }}</h4><span class="text-[10px] text-slate-500">Evaluator: {{ $evaluation['evaluator_name'] ?? 'Unavailable' }}</span></div>
                    <dl class="mt-3 grid grid-cols-1 gap-x-4 gap-y-2 sm:grid-cols-2 lg:grid-cols-4">@foreach($evaluation['categories'] as $category => $value)<div class="rounded-lg bg-white p-2"><dt class="text-[9px] font-bold uppercase text-slate-400">{{ str_replace('_', ' ', $category) }}</dt><dd class="mt-1 text-xs font-semibold text-slate-700">{{ $value ?: 'Not assessed' }}</dd></div>@endforeach</dl>
                    @if($evaluation['comments'])<div class="mt-3 rounded-lg border border-indigo-100 bg-indigo-50 p-3"><h5 class="text-[10px] font-extrabold uppercase text-indigo-800">Evaluator comments</h5><p class="mt-1 whitespace-pre-line text-xs leading-5 text-indigo-950">{{ $evaluation['comments'] }}</p></div>@endif
                </article>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-xs text-slate-400">No performance evaluations were recorded for this period.</div>
            @endforelse
        </div>
    </article>
</section>
