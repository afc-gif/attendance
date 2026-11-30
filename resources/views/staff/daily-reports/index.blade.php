@extends('layouts.app')
@section('title', 'Daily Report')
@section('content')
<div class="space-y-4">
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-5">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-[10px] uppercase tracking-widest font-extrabold text-indigo-600">Daily Reporting</p>
                <h1 class="mt-1 text-xl font-black text-slate-900">{{ now()->format('l, M j') }}</h1>
                <p class="mt-1 text-xs text-slate-500">Daily reports should be submitted by {{ $deadlineDisplay }}.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full text-[10px] font-black {{ !$employee->daily_reporting_required ? 'bg-slate-100 text-slate-600' : ($todayReport ? 'bg-emerald-100 text-emerald-800' : ($todayRecord ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600')) }}">
                @if(!$employee->daily_reporting_required) Not required
                @elseif($todayReport) {{ $todayReport->status === 'returned' ? 'Returned for correction' : ($todayReport->status === 'approved' ? 'Reviewed/approved' : 'Submitted') }}{{ $todayReport->late_at_submission ? ' · Late' : '' }}
                @elseif($todayRecord) Pending
                @else Check-in required
                @endif
            </span>
        </div>
    </div>

    @if($employee->daily_reporting_required)
        @if(!$todayRecord)
            <div class="p-4 rounded-2xl border border-amber-200 bg-amber-50 text-xs text-amber-900">
                Check in successfully before submitting today's report.
            </div>
        @else
            <form method="POST" action="{{ route('staff.daily-reports.store') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="report_date" value="{{ now()->toDateString() }}">
                @include('staff.daily-reports._form', ['report' => $todayReport])
            </form>
        @endif

        @if($missingDates)
            <div class="bg-white rounded-2xl border border-amber-200 p-4">
                <h2 class="text-sm font-extrabold">Missed reports with a check-in</h2>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach($missingDates as $date)
                        <button type="button" onclick="const form=document.getElementById('late-report'); form.querySelector('[name=report_date]').value='{{ $date }}'; form.classList.remove('hidden')" class="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-xs font-bold text-amber-900">
                            Submit {{ \Carbon\Carbon::parse($date)->format('M j') }}
                        </button>
                    @endforeach
                </div>
                <form id="late-report" method="POST" action="{{ route('staff.daily-reports.store') }}" class="hidden mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="late-date" value="">
                    <input type="hidden" name="report_date" value="">
                    @include('staff.daily-reports._form', ['report' => null])
                </form>
            </div>
        @endif
    @endif

    <div class="space-y-3">
        <h2 class="text-sm font-extrabold px-1">Previous reports</h2>
        @forelse($previousReports as $report)
            <article class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-black">{{ $report->report_date->format('M j, Y') }}</p>
                        <p class="text-[10px] text-slate-500">{{ $report->submitted_at?->format('g:i A') }}{{ $report->late_at_submission ? ' · Submitted late' : '' }}</p>
                    </div>
                    <span class="text-[10px] font-black rounded-full px-2.5 py-1 {{ $report->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($report->status === 'returned' ? 'bg-rose-100 text-rose-800' : 'bg-indigo-100 text-indigo-800') }}">
                        {{ ucfirst(str_replace('_',' ', $report->status)) }}
                    </span>
                </div>
                @if($report->reviews->first())
                    <p class="mt-3 text-xs text-slate-600"><strong>Latest HR review:</strong> {{ $report->reviews->first()->comments ?: ucfirst($report->reviews->first()->decision) }}</p>
                @endif
                @if($report->work_completed)
                    <p class="mt-3 text-xs text-slate-700 whitespace-pre-line">{{ $report->work_completed }}</p>
                @endif
                @if(in_array($report->status, ['approved', 'closed'], true))
                    <p class="mt-3 border-t border-slate-100 pt-3 text-xs text-slate-500">This report is read-only. Contact HR if a correction is needed.</p>
                @else
                    <details class="mt-3 border-t border-slate-100 pt-3">
                        <summary class="cursor-pointer text-xs font-bold text-indigo-700">Update report</summary>
                        <form method="POST" action="{{ route('staff.daily-reports.store') }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="report_date" value="{{ $report->report_date->toDateString() }}">
                            @include('staff.daily-reports._form', ['report' => $report])
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <div class="bg-white rounded-2xl border border-dashed border-slate-300 p-6 text-center text-xs text-slate-400">No reports submitted yet.</div>
        @endforelse
        {{ $previousReports->links() }}
    </div>
</div>
@endsection
