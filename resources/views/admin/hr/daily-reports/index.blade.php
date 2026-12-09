@extends('layouts.admin')
@section('title', 'Daily Reporting')
@section('content')
<div class="space-y-6">
    <div><p class="text-xs font-bold text-indigo-600">HR Management</p><h1 class="text-2xl font-extrabold text-slate-900">Daily Reporting Register</h1><p class="mt-1 text-xs text-slate-500">Reporting deadline: {{ $deadlineDisplay }}.</p></div>
    <form method="GET" class="grid grid-cols-1 md:grid-cols-4 lg:grid-cols-7 gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <label class="text-xs font-bold text-slate-600">Date<input type="date" name="date" value="{{ $selectedDate }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
        <label class="text-xs font-bold text-slate-600">Company<select name="company" class="mt-1 w-full rounded-lg border-slate-300"><option value="">All</option>@foreach(['ARTSCI','AFC'] as $company)<option value="{{ $company }}" @selected(request('company') === $company)>{{ $company }}</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600">Department<select name="department_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">All</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected((string) request('department_id') === (string) $department->id)>{{ $department->name }}</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600">Employee<select name="employee_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">All</option>@foreach($employeeOptions as $option)<option value="{{ $option->id }}" @selected((string) request('employee_id') === (string) $option->id)>{{ $option->full_name }}</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600">Submission<select name="submission_status" class="mt-1 w-full rounded-lg border-slate-300"><option value="">All</option>@foreach(['submitted'=>'Submitted','pending'=>'Pending','late'=>'Late','excused'=>'Excused','not_due'=>'Not yet due'] as $value=>$label)<option value="{{ $value }}" @selected(request('submission_status') === $value)>{{ $label }}</option>@endforeach</select></label>
        <label class="text-xs font-bold text-slate-600">Review<select name="review_status" class="mt-1 w-full rounded-lg border-slate-300"><option value="">All</option>@foreach(['unreviewed'=>'Unreviewed','approved'=>'Approved','returned'=>'Returned'] as $value=>$label)<option value="{{ $value }}" @selected(request('review_status') === $value)>{{ $label }}</option>@endforeach</select></label>
        <button class="self-end rounded-lg bg-indigo-600 px-4 py-2.5 text-xs font-bold text-white">Apply filters</button>
    </form>
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="w-full min-w-[760px] text-xs">
            <thead class="bg-slate-50 text-left text-slate-500"><tr><th class="p-3">Employee</th><th class="p-3">Company</th><th class="p-3">Check-in</th><th class="p-3">Report status</th><th class="p-3 text-right">Actions</th></tr></thead>
            <tbody>
            @forelse($employees as $row)
                <tr class="border-t border-slate-100">
                    <td class="p-3"><strong>{{ $row->employee->full_name }}</strong><div class="text-slate-500">{{ $row->employee->employee_id }}</div></td>
                    <td class="p-3">{{ $row->employee->company }}</td>
                    <td class="p-3">{{ $row->attendance?->check_in_at?->format('g:i A') ?? '—' }}</td>
                    <td class="p-3"><span class="rounded-full px-2.5 py-1 font-bold bg-slate-100 text-slate-700">{{ $row->status }}</span></td>
                    <td class="p-3 text-right">
                        <a href="{{ route('admin.hr.daily-reports.evaluate.form', ['employee' => $row->employee, 'evaluation_date' => $selectedDate]) }}" class="mr-1 inline-block rounded-lg bg-indigo-600 px-3 py-2 font-bold text-white">Evaluate</a>
                        @if($row->exception)
                            <details class="mb-2 text-left">
                                <summary class="cursor-pointer font-bold text-indigo-700">Exception history ({{ $row->exception->history->count() }})</summary>
                                <div class="mt-2 max-h-56 space-y-2 overflow-y-auto rounded-lg bg-slate-50 p-3">
                                    <p class="text-[11px] font-bold">Current: {{ ucfirst(str_replace('_', ' ', $row->exception->exception_type)) }} — {{ $row->exception->reason }}</p>
                                    @forelse($row->exception->history as $change)
                                        <div class="border-t border-slate-200 pt-2 text-[11px]">
                                            <p class="font-bold">{{ ucfirst($change->action) }} by {{ $change->actor_name }} · {{ $change->recorded_at->format('M j, Y g:i A') }}</p>
                                            @if($change->previous_exception_type)
                                                <p class="text-slate-600">Previous: {{ ucfirst(str_replace('_', ' ', $change->previous_exception_type)) }} — {{ $change->previous_reason }}</p>
                                            @else
                                                <p class="text-slate-600">Previous: none</p>
                                            @endif
                                            <p class="text-slate-600">New: {{ ucfirst(str_replace('_', ' ', $change->new_exception_type)) }} — {{ $change->new_reason }}</p>
                                        </div>
                                    @empty
                                        <p class="text-[11px] text-slate-500">No audit entries were recorded before exception history was enabled.</p>
                                    @endforelse
                                </div>
                            </details>
                        @endif
                        @if($row->report)<a href="{{ route('admin.hr.daily-reports.show', $row->report) }}" class="rounded-lg border border-indigo-200 px-3 py-2 font-bold text-indigo-700">Open report</a>
                        @elseif($row->attendance || $row->exception)
                            <form method="POST" action="{{ route('admin.hr.daily-reports.excuse') }}" class="inline-flex items-center gap-2">@csrf<input type="hidden" name="employee_id" value="{{ $row->employee->id }}"><input type="hidden" name="exception_date" value="{{ $selectedDate }}"><select name="exception_type" class="rounded-lg border-slate-300"><option value="approved_leave" @selected($row->exception?->exception_type === 'approved_leave')>Approved leave</option><option value="off_day" @selected($row->exception?->exception_type === 'off_day')>Off day</option><option value="authorized_exception" @selected($row->exception?->exception_type === 'authorized_exception')>Authorized exception</option><option value="closed" @selected($row->exception?->exception_type === 'closed')>Close report</option></select><input name="reason" required maxlength="2000" placeholder="Mandatory reason" value="{{ $row->exception?->reason }}" class="w-40 rounded-lg border-slate-300"><button class="rounded-lg border border-slate-300 px-3 py-2 font-bold">{{ $row->exception ? 'Update exception' : 'Excuse / close' }}</button></form>
                        @endif
                        <a href="{{ route('admin.hr.daily-reports.history', $row->employee) }}" class="ml-1 rounded-lg px-2 py-2 font-bold text-slate-600">History</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-8 text-center text-slate-400">No employees match these filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $employees->links() }}
</div>
@endsection
