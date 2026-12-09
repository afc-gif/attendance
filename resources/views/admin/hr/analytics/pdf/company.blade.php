<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 28px 30px 38px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; line-height: 1.45; color: #172033; }
        h1, h2, h3, p { margin: 0; }
        h1 { font-size: 20px; color: #111827; }
        h2 { margin-bottom: 8px; font-size: 12px; color: #111827; }
        h3 { font-size: 9px; }
        .muted { color: #64748b; }
        .small { font-size: 7px; }
        .header { border-bottom: 2px solid #4f46e5; padding-bottom: 12px; margin-bottom: 14px; }
        .eyebrow { color: #4f46e5; font-size: 7px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
        .period { margin-top: 5px; color: #475569; }
        .scope { float: right; padding: 6px 9px; background: #eef2ff; border-radius: 4px; color: #3730a3; font-weight: bold; }
        .section { margin: 14px 0; page-break-inside: avoid; }
        .cards { width: 100%; border-collapse: separate; border-spacing: 5px; margin: -5px; }
        .card { width: 25%; padding: 8px; border: 1px solid #dbe2ea; background: #f8fafc; vertical-align: top; }
        .label { color: #64748b; font-size: 7px; font-weight: bold; text-transform: uppercase; }
        .value { margin-top: 4px; color: #111827; font-size: 15px; font-weight: bold; }
        .detail { margin-top: 3px; color: #64748b; font-size: 7px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { padding: 5px; background: #f1f5f9; color: #475569; font-size: 7px; text-align: left; }
        table.data td { padding: 5px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .right { text-align: right !important; }
        .bar-track { height: 7px; width: 100%; background: #e2e8f0; }
        .bar { height: 7px; background: #4f46e5; }
        .bar-sky { background: #0284c7; }
        .stack { height: 8px; width: 100%; background: #e2e8f0; }
        .stack-segment { display: inline-block; height: 8px; }
        .legend { display: inline-block; margin: 3px 8px 0 0; color: #475569; font-size: 7px; }
        .legend i { display: inline-block; width: 7px; height: 7px; margin-right: 3px; }
        .observations { padding: 8px 10px; background: #f8fafc; border-left: 3px solid #4f46e5; }
        .recommendations { padding: 8px 10px; background: #fffbeb; border-left: 3px solid #d97706; }
        ul { margin: 4px 0 0; padding-left: 15px; }
        li { margin: 3px 0; }
        .footer { position: fixed; bottom: -22px; left: 0; right: 0; padding-top: 5px; border-top: 1px solid #cbd5e1; color: #64748b; font-size: 7px; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    @php
        $reporting = $data['daily_reporting'];
        $attendance = $data['attendance'];
        $tasks = $data['tasks'];
        $reportingRate = $reporting['eligible_employee_days'] > 0 ? number_format($reporting['compliance_percentage'], 2).'%' : 'N/A';
        $coverageRate = $attendance['scheduled_attendance_days'] > 0 ? number_format($attendance['coverage_percentage'], 2).'%' : 'N/A';
        $punctualityDenominator = $attendance['present_days'] + $attendance['late_days'];
        $punctualityRate = $punctualityDenominator > 0 ? number_format($attendance['punctuality_percentage'], 2).'%' : 'N/A';
    @endphp
    <div class="header">
        <span class="scope">{{ $data['scope']['company'] ?? 'ARTSCI + AFC' }}</span>
        <div class="eyebrow">ARTSCI · HR Analytics</div>
        <h1>Company Analytics Report</h1>
        <p class="period">{{ ucfirst($data['period']['type']) }} · {{ $data['period']['start_date'] }} to {{ $data['period']['end_date'] }} · {{ $data['period']['timezone'] }}</p>
        <p class="muted small">{{ $data['scope']['department_name'] ? 'Department: '.$data['scope']['department_name'].' · ' : '' }}{{ $data['scope']['active_employee_count'] }} active employees in scope · Generated {{ now(config('app.timezone'))->format('d M Y, H:i') }}</p>
    </div>

    <section class="section">
        <h2>Reporting, attendance and workload</h2>
        <table class="cards"><tr>
            <td class="card"><div class="label">Reporting compliance</div><div class="value">{{ $reportingRate }}</div><div class="detail">{{ $reporting['reports_submitted'] }} / {{ $reporting['eligible_employee_days'] }} eligible days</div></td>
            <td class="card"><div class="label">Late submissions</div><div class="value">{{ $reporting['late_submissions'] }}</div><div class="detail">Stored late flags</div></td>
            <td class="card"><div class="label">Attendance coverage</div><div class="value">{{ $coverageRate }}</div><div class="detail">{{ $attendance['recorded_attendance_days'] }} / {{ $attendance['scheduled_attendance_days'] }} scheduled days</div></td>
            <td class="card"><div class="label">Punctuality</div><div class="value">{{ $punctualityRate }}</div><div class="detail">{{ $attendance['present_days'] }} present · {{ $attendance['late_days'] }} late</div></td>
        </tr><tr>
            <td class="card"><div class="label">Confirmed absences</div><div class="value">{{ $attendance['confirmed_absence_days'] }}</div><div class="detail">Explicit absent records</div></td>
            <td class="card"><div class="label">Assignment episodes</div><div class="value">{{ $tasks['assignment_episodes_created'] }}</div><div class="detail">{{ $tasks['unique_tasks_with_new_episodes'] }} unique tasks</div></td>
            <td class="card"><div class="label">Completed / cancelled</div><div class="value">{{ $tasks['completed_assignment_episodes'] }} / {{ $tasks['cancelled_assignment_episodes'] }}</div><div class="detail">Episodes in period</div></td>
            <td class="card"><div class="label">Current overdue</div><div class="value">{{ $tasks['current_overdue_assignments'] }}</div><div class="detail">Current open assignments</div></td>
        </tr></table>
        <p class="muted small" style="margin-top:10px">Attendance punctuality is present records divided by present plus late records. Missing records are coverage gaps, not confirmed absences. Current overdue counts are not historical reconstructions.</p>
    </section>

    <section class="section">
        <h2>Current vs previous period</h2>
        <p class="muted small" style="margin-bottom:6px">Previous period: {{ $data['comparison']['period']['start_date'] }} to {{ $data['comparison']['period']['end_date'] }}</p>
        <table class="data">
            <thead><tr><th>Metric</th><th class="right">Current</th><th class="right">Previous</th><th class="right">Change</th></tr></thead>
            <tbody>
            @foreach([
                'reports_submitted' => 'Reports submitted',
                'late_submissions' => 'Late submissions',
                'recorded_attendance_days' => 'Recorded attendance days',
                'completed_assignment_episodes' => 'Completed assignment episodes',
                'evaluation_count' => 'Performance evaluations',
            ] as $key => $label)
                @php
                    $comparison = $data['comparison']['metrics'][$key];
                @endphp
                <tr><td>{{ $label }}</td><td class="right">{{ number_format($comparison['current'], 2) }}</td><td class="right">{{ number_format($comparison['previous'], 2) }}</td><td class="right">{{ $comparison['change'] > 0 ? '+' : '' }}{{ number_format($comparison['change'], 2) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </section>

    <section class="section">
        <h2>Daily trends and visual summary</h2>
        <table class="data">
            <thead><tr><th>Date</th><th>Reports submitted / eligible</th><th>Attendance recorded / scheduled</th><th>Present / late</th><th>Task episodes created / completed</th><th>Evaluations</th></tr></thead>
            <tbody>
            @foreach($reporting['trend'] as $index => $day)
                @php
                    $attendanceDay = $attendance['trend'][$index];
                    $reportBar = $day['eligible_employee_days'] > 0 ? ($day['submitted'] / $day['eligible_employee_days']) * 100 : 0;
                    $attendanceBar = $attendanceDay['scheduled_employee_days'] > 0 ? ($attendanceDay['recorded_attendance_days'] / $attendanceDay['scheduled_employee_days']) * 100 : 0;
                @endphp
                <tr>
                    <td>{{ \Carbon\Carbon::parse($day['date'])->format('D, M j') }}</td>
                    <td>{{ $day['submitted'] }} / {{ $day['eligible_employee_days'] }}<div class="bar-track"><div class="bar" style="width: {{ $reportBar }}%"></div></div></td>
                    <td>{{ $attendanceDay['recorded_attendance_days'] }} / {{ $attendanceDay['scheduled_employee_days'] }}<div class="bar-track"><div class="bar bar-sky" style="width: {{ $attendanceBar }}%"></div></div></td>
                    <td>{{ $attendanceDay['present_days'] }} / {{ $attendanceDay['late_days'] }}</td>
                    <td>{{ $tasks['assignment_created_trend'][$index]['count'] ?? 0 }} / {{ $tasks['completion_trend'][$index]['count'] ?? 0 }}</td>
                    <td>{{ $data['performance']['trend'][$index]['evaluations'] ?? 0 }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>

    <section class="section page-break">
        <h2>Performance evaluation category distributions</h2>
        <p class="muted small" style="margin-bottom:7px">Existing categorical values only. No synthetic score, weighted average or ranking is calculated.</p>
        <table class="data">
            <thead><tr><th>Category</th><th>Excellent</th><th>Good</th><th>Satisfactory</th><th>Needs Improvement</th><th>Poor</th><th>N/A</th><th>Unassessed</th></tr></thead>
            <tbody>
            @foreach($data['performance']['distributions'] as $category => $distribution)
                @php
                    $outcomeColors = ['Excellent' => '#059669', 'Good' => '#0284c7', 'Satisfactory' => '#4f46e5', 'Needs Improvement' => '#d97706', 'Poor' => '#dc2626'];
                    $total = array_sum($distribution['outcomes']);
                @endphp
                <tr>
                    <td>{{ ucwords(str_replace('_', ' ', $category)) }}<div class="stack" style="margin-top:3px">@if($total > 0)@foreach($outcomeColors as $outcome => $color)@if(($distribution['outcomes'][$outcome] ?? 0) > 0)<span class="stack-segment" style="width: {{ (($distribution['outcomes'][$outcome] / $total) * 100) }}%; background: {{ $color }}"></span>@endif @endforeach @endif</div></td>
                    @foreach(['Excellent', 'Good', 'Satisfactory', 'Needs Improvement', 'Poor'] as $outcome)<td>{{ $distribution['outcomes'][$outcome] ?? 0 }}</td>@endforeach
                    <td>{{ $distribution['not_applicable'] }}</td><td>{{ $distribution['not_assessed'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="muted small" style="margin-top:6px">Evaluations recorded in period: {{ $data['performance']['evaluation_count'] }}.</p>
    </section>

    <section class="section">
        <h2>Management observations</h2>
        <div class="observations"><ul>@foreach($insights['observations'] as $item)<li>{{ $item }}</li>@endforeach</ul></div>
    </section>
    <section class="section">
        <h2>Suggested follow-up</h2>
        <div class="recommendations"><ul>@foreach($insights['recommendations'] as $item)<li>{{ $item }}</li>@endforeach</ul></div>
    </section>

    <div class="footer">Confidential HR analytics · Source: existing reporting, attendance, evaluation and employee task records · {{ $data['period']['timezone'] }}</div>
</body>
</html>
