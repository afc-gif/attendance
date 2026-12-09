@extends('layouts.admin')

@section('title', 'HR Analytics')

@section('content')
<div class="space-y-5 sm:space-y-6">
    <section class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-[10px] font-extrabold uppercase tracking-[0.18em] text-indigo-600">People Operations</p>
            <h1 class="mt-1 text-2xl font-black tracking-tight text-slate-900">HR Analytics</h1>
            <p class="mt-1 max-w-2xl text-xs leading-5 text-slate-500">Period summaries generated from existing daily reports, attendance records, evaluations and employee task history.</p>
        </div>
        @if($data)
            <div class="flex flex-col gap-2 self-start sm:flex-row sm:items-center sm:self-auto">
                <div class="rounded-xl border border-indigo-100 bg-indigo-50 px-3 py-2 text-xs font-bold text-indigo-800">
                    {{ $data['scope']['company'] ?? 'ARTSCI + AFC' }} · {{ ucfirst($data['period']['type']) }} · {{ $data['period']['start_date'] }} to {{ $data['period']['end_date'] }}
                </div>
                @if($employee)
                    <a href="{{ route('admin.hr.analytics.employee.export', array_merge(['employee' => $employee->id], array_filter(['company' => $company, 'department_id' => $filters['department_id'] ?? null, 'period' => $periodType, 'date' => $date], fn ($value) => $value !== null && $value !== ''))) }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-900 px-3 py-2 text-xs font-extrabold text-white hover:bg-slate-700">Download PDF</a>
                @else
                    <a href="{{ route('admin.hr.analytics.export', array_filter(['company' => $company, 'department_id' => $filters['department_id'] ?? null, 'period' => $periodType, 'date' => $date], fn ($value) => $value !== null && $value !== '')) }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-900 px-3 py-2 text-xs font-extrabold text-white hover:bg-slate-700">Download PDF</a>
                @endif
            </div>
        @endif
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <form method="GET" action="{{ route('admin.hr.analytics.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-6 xl:items-end">
            <div>
                <label for="company" class="mb-1.5 block text-[11px] font-extrabold text-slate-600">Company</label>
                <select id="company" name="company" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-xs font-semibold text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
                    <option value="">{{ auth()->user()->isSuperAdmin() ? 'Combined: ARTSCI + AFC' : 'Select a company' }}</option>
                    @foreach(['ARTSCI', 'AFC'] as $companyOption)
                        <option value="{{ $companyOption }}" @selected($company === $companyOption)>{{ $companyOption }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="period" class="mb-1.5 block text-[11px] font-extrabold text-slate-600">Reporting period</label>
                <select id="period" name="period" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-xs font-semibold text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
                    <option value="weekly" @selected($periodType === 'weekly')>Weekly (Monday–Sunday)</option>
                    <option value="monthly" @selected($periodType === 'monthly')>Monthly</option>
                </select>
            </div>
            <div>
                <label for="date" class="mb-1.5 block text-[11px] font-extrabold text-slate-600">A date in the period</label>
                <input id="date" name="date" type="date" value="{{ $date }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-xs font-semibold text-slate-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
            </div>
            <div>
                <label for="department_id" class="mb-1.5 block text-[11px] font-extrabold text-slate-600">Department</label>
                <select id="department_id" name="department_id" @disabled(!$company) class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-xs font-semibold text-slate-800 disabled:bg-slate-100 disabled:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
                    <option value="">All departments</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}" @selected((string)($filters['department_id'] ?? '') === (string)$department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="employee_id" class="mb-1.5 block text-[11px] font-extrabold text-slate-600">Employee</label>
                <select id="employee_id" name="employee_id" @disabled(!$company) class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-xs font-semibold text-slate-800 disabled:bg-slate-100 disabled:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-100">
                    <option value="">Company / department view</option>
                    @foreach($employeeOptions as $employeeOption)
                        <option value="{{ $employeeOption->id }}" @selected((string)($filters['employee_id'] ?? '') === (string)$employeeOption->id)>{{ $employeeOption->full_name }} · {{ $employeeOption->employee_id }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="min-h-10 flex-1 rounded-lg bg-indigo-600 px-4 py-2.5 text-xs font-extrabold text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-300">Apply filters</button>
                <a href="{{ route('admin.hr.analytics.index') }}" class="min-h-10 rounded-lg border border-slate-300 px-3 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50">Reset</a>
            </div>
        </form>
        @if(!$company && !auth()->user()->isSuperAdmin())
            <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">Select ARTSCI or AFC to load its analytics. Company data is kept separate for HR users.</p>
        @elseif(!$company && auth()->user()->isSuperAdmin())
            <p class="mt-3 rounded-lg bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-800">Combined reporting is available to Super Admin. Choose a company to filter by department or employee.</p>
        @endif
    </section>

    @if($data)
        @if($employee)
            <section class="flex flex-col gap-3 rounded-2xl border border-indigo-100 bg-gradient-to-r from-indigo-50 to-white p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                <div>
                    <p class="text-[10px] font-extrabold uppercase tracking-widest text-indigo-600">Individual employee analytics</p>
                    <h2 class="mt-1 text-lg font-black text-slate-900">{{ $employee->full_name }}</h2>
                    <p class="mt-1 text-xs text-slate-600">{{ $employee->employee_id }} · {{ $employee->company }} · {{ $employee->department?->name ?? 'No department' }}</p>
                </div>
                <a href="{{ route('admin.hr.analytics.index', array_filter(['company' => $company, 'department_id' => $filters['department_id'] ?? null, 'period' => $periodType, 'date' => $date])) }}" class="self-start rounded-lg border border-indigo-200 bg-white px-3 py-2 text-xs font-bold text-indigo-700 hover:bg-indigo-50 sm:self-auto">Back to company view</a>
            </section>
        @endif

        <section class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
            @php
                $reportingRate = $data['daily_reporting']['eligible_employee_days'] > 0
                    ? number_format($data['daily_reporting']['compliance_percentage'], 2).'%'
                    : 'N/A';
                $coverageRate = $data['attendance']['scheduled_attendance_days'] > 0
                    ? number_format($data['attendance']['coverage_percentage'], 2).'%'
                    : 'N/A';
                $punctualityDenominator = $data['attendance']['present_days'] + $data['attendance']['late_days'];
                $punctualityRate = $punctualityDenominator > 0
                    ? number_format($data['attendance']['punctuality_percentage'], 2).'%'
                    : 'N/A';
                $cards = [
                    ['Daily reporting compliance', $reportingRate, $data['daily_reporting']['reports_submitted'].' / '.$data['daily_reporting']['eligible_employee_days'].' eligible days', 'indigo'],
                    ['Late submissions', $data['daily_reporting']['late_submissions'], 'Based on stored submitted_late values', 'amber'],
                    ['Attendance coverage', $coverageRate, $data['attendance']['recorded_attendance_days'].' / '.$data['attendance']['scheduled_attendance_days'].' scheduled days', 'sky'],
                    ['Punctuality', $punctualityRate, $data['attendance']['present_days'].' on time · '.$data['attendance']['late_days'].' late', 'emerald'],
                    ['Confirmed absences', $data['attendance']['confirmed_absence_days'], 'Records explicitly marked absent', 'rose'],
                    ['Current overdue tasks', $data['tasks']['current_overdue_assignments'], 'Open assignment episodes only', 'orange'],
                ];
            @endphp
            @foreach($cards as [$label, $value, $detail, $color])
                <article class="min-w-0 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4">
                    <h2 class="min-h-8 text-[10px] font-extrabold uppercase leading-4 tracking-wide text-slate-500">{{ $label }}</h2>
                    <p class="mt-2 break-words text-xl font-black text-{{ $color }}-700 sm:text-2xl">{{ $value }}</p>
                    <p class="mt-1 text-[10px] leading-4 text-slate-500">{{ $detail }}</p>
                </article>
            @endforeach
        </section>

        <section class="grid grid-cols-1 gap-5 2xl:grid-cols-3">
            <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5 2xl:col-span-2">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div><h2 class="text-sm font-black text-slate-900">Current vs previous period</h2><p class="mt-1 text-[11px] text-slate-500">Comparisons use the same selected employee/company scope.</p></div>
                    <span class="text-[10px] font-bold text-slate-500">Previous: {{ $data['comparison']['period']['start_date'] }} – {{ $data['comparison']['period']['end_date'] }}</span>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full min-w-[560px] text-left text-xs">
                        <thead><tr class="border-b border-slate-200 text-[10px] uppercase tracking-wide text-slate-400"><th class="px-2 py-2">Metric</th><th class="px-2 py-2 text-right">Current</th><th class="px-2 py-2 text-right">Previous</th><th class="px-2 py-2 text-right">Change</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach([
                                'reports_submitted' => 'Reports submitted', 'late_submissions' => 'Late submissions',
                                'recorded_attendance_days' => 'Recorded attendance days', 'completed_assignment_episodes' => 'Completed assignment episodes',
                                'evaluation_count' => 'Performance evaluations',
                            ] as $key => $label)
                                @php
                                    $comparison = $data['comparison']['metrics'][$key];
                                @endphp
                                <tr><th class="px-2 py-2.5 font-bold text-slate-700">{{ $label }}</th><td class="px-2 py-2.5 text-right font-semibold text-slate-700">{{ number_format($comparison['current'], 2) }}</td><td class="px-2 py-2.5 text-right text-slate-500">{{ number_format($comparison['previous'], 2) }}</td><td class="px-2 py-2.5 text-right font-bold {{ $comparison['change'] > 0 ? 'text-emerald-700' : ($comparison['change'] < 0 ? 'text-rose-700' : 'text-slate-500') }}">{{ $comparison['change'] > 0 ? '+' : '' }}{{ number_format($comparison['change'], 2) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <h2 class="text-sm font-black text-slate-900">Task activity</h2>
                <p class="mt-1 text-[11px] text-slate-500">Episodes are counted separately from unique tasks.</p>
                <dl class="mt-4 space-y-3">
                    @foreach([
                        'Assignment episodes created' => $data['tasks']['assignment_episodes_created'],
                        'Unique tasks with new assignments' => $data['tasks']['unique_tasks_with_new_episodes'],
                        'Employees assigned' => $data['tasks']['unique_employees_assigned'],
                        'Completed episodes' => $data['tasks']['completed_assignment_episodes'],
                        'Cancelled episodes' => $data['tasks']['cancelled_assignment_episodes'],
                        'Current outstanding assignments' => $data['tasks']['current_outstanding_assignments'],
                        'Currently pending' => max(0, $data['tasks']['current_outstanding_assignments'] - $data['tasks']['currently_acknowledged_assignments'] - $data['tasks']['currently_in_progress_assignments']),
                        'Currently acknowledged' => $data['tasks']['currently_acknowledged_assignments'],
                        'Currently in progress' => $data['tasks']['currently_in_progress_assignments'],
                        'Current overdue' => $data['tasks']['current_overdue_assignments'],
                    ] as $label => $value)
                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 text-xs"><dt class="text-slate-600">{{ $label }}</dt><dd class="font-black text-slate-900">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </article>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div><h2 class="text-sm font-black text-slate-900">Daily trends</h2><p class="mt-1 text-[11px] text-slate-500">Bars are scaled within each metric. Empty attendance days are not counted as confirmed absences.</p></div>
                <span class="text-[10px] font-semibold text-slate-400">{{ count($data['daily_reporting']['trend']) }} dates · {{ $data['period']['timezone'] }}</span>
            </div>
            <div class="mt-4 overflow-x-auto pb-2">
                <div class="grid min-w-max grid-flow-col auto-cols-[7.25rem] gap-2 sm:auto-cols-[8.5rem]">
                    @foreach($data['daily_reporting']['trend'] as $index => $day)
                        @php
                            $attendanceDay = $data['attendance']['trend'][$index];
                            $taskCreated = $data['tasks']['assignment_created_trend'][$index]['count'] ?? 0;
                            $taskCompleted = $data['tasks']['completion_trend'][$index]['count'] ?? 0;
                            $reportRate = $day['eligible_employee_days'] > 0 ? ($day['submitted'] / $day['eligible_employee_days']) * 100 : 0;
                            $attendanceRate = $attendanceDay['scheduled_employee_days'] > 0 ? ($attendanceDay['recorded_attendance_days'] / $attendanceDay['scheduled_employee_days']) * 100 : 0;
                        @endphp
                        <article class="rounded-xl border border-slate-200 bg-slate-50 p-3" aria-label="Trends for {{ $day['date'] }}">
                            <h3 class="text-[10px] font-black text-slate-800">{{ \Carbon\Carbon::parse($day['date'])->format('D, M j') }}</h3>
                            <div class="mt-3 space-y-3 text-[10px]">
                                <div><div class="flex justify-between gap-1 text-slate-500"><span>Reports</span><span>{{ $day['submitted'] }}/{{ $day['eligible_employee_days'] }}</span></div><div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-200"><div class="h-full rounded-full bg-indigo-500" style="width: {{ $reportRate }}%"></div></div></div>
                                <div><div class="flex justify-between gap-1 text-slate-500"><span>Attendance</span><span>{{ $attendanceDay['recorded_attendance_days'] }}/{{ $attendanceDay['scheduled_employee_days'] }}</span></div><div class="mt-1 h-1.5 overflow-hidden rounded-full bg-slate-200"><div class="h-full rounded-full bg-sky-500" style="width: {{ $attendanceRate }}%"></div></div></div>
                                <div class="flex justify-between gap-1 text-slate-500"><span>On time / late</span><span class="font-bold text-slate-700">{{ $attendanceDay['present_days'] }} / {{ $attendanceDay['late_days'] }}</span></div>
                                <div class="flex justify-between gap-1 text-slate-500"><span>Tasks created / done</span><span class="font-bold text-slate-700">{{ $taskCreated }} / {{ $taskCompleted }}</span></div>
                                <div class="flex justify-between gap-1 text-slate-500"><span>Evaluations</span><span class="font-bold text-slate-700">{{ $data['performance']['trend'][$index]['evaluations'] ?? 0 }}</span></div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="grid grid-cols-1 gap-5 xl:grid-cols-2">
            <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <h2 class="text-sm font-black text-slate-900">Performance evaluation categories</h2>
                <p class="mt-1 text-[11px] text-slate-500">Existing categorical responses only. No combined score or ranking is calculated.</p>
                <div class="mt-4 space-y-4">
                    @foreach($data['performance']['distributions'] as $category => $distribution)
                        @php
                            $categoryTotal = array_sum($distribution['outcomes']);
                        @endphp
                        <div>
                            <div class="mb-1 flex flex-wrap items-center justify-between gap-2"><h3 class="text-xs font-extrabold capitalize text-slate-700">{{ str_replace('_', ' ', $category) }}</h3><span class="text-[10px] text-slate-400">{{ $categoryTotal }} rated · {{ $distribution['not_applicable'] }} N/A · {{ $distribution['not_assessed'] }} unassessed</span></div>
                            <div class="flex h-3 overflow-hidden rounded-full bg-slate-100" role="img" aria-label="{{ str_replace('_', ' ', $category) }} evaluation category distribution">
                                @foreach($distribution['outcomes'] as $outcome => $count)
                                    @if($categoryTotal > 0 && $count > 0)
                                        <div class="h-full {{ match($outcome) {'Excellent' => 'bg-emerald-500', 'Good' => 'bg-lime-500', 'Satisfactory' => 'bg-sky-500', 'Needs Improvement' => 'bg-amber-500', default => 'bg-rose-500'} }}" style="width: {{ ($count / $categoryTotal) * 100 }}%" title="{{ $outcome }}: {{ $count }}"></div>
                                    @endif
                                @endforeach
                            </div>
                            <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-[9px] text-slate-500">
                                @foreach($distribution['outcomes'] as $outcome => $count)<span>{{ $outcome }} {{ $count }}</span>@endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </article>

            <div class="space-y-5">
                <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-black text-slate-900">Management observations</h2>
                    <ul class="mt-3 space-y-2 text-xs leading-5 text-slate-600">
                        @foreach($insights['observations'] as $observation)<li class="flex gap-2"><span class="mt-0.5 text-indigo-500">•</span><span>{{ $observation }}</span></li>@endforeach
                    </ul>
                </article>
                <article class="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 shadow-sm sm:p-5">
                    <h2 class="text-sm font-black text-amber-950">Suggested follow-up</h2>
                    <ul class="mt-3 space-y-2 text-xs leading-5 text-amber-900">
                        @foreach($insights['recommendations'] as $recommendation)<li class="flex gap-2"><span class="mt-0.5 font-black">→</span><span>{{ $recommendation }}</span></li>@endforeach
                    </ul>
                </article>
            </div>
        </section>

        @if($employee)
            @include('admin.hr.analytics._individual')
        @endif
    @else
        <section class="rounded-2xl border border-dashed border-slate-300 bg-white px-5 py-12 text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 text-xl font-black text-indigo-600">A</div>
            <h2 class="mt-4 text-base font-black text-slate-900">Choose an analytics scope</h2>
            <p class="mx-auto mt-2 max-w-lg text-xs leading-5 text-slate-500">Select ARTSCI or AFC to view separate company analytics. Super Admin can leave company set to combined for an authorized cross-company summary.</p>
        </section>
    @endif
</div>
@endsection
