<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 26px 28px 36px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; line-height: 1.45; color: #172033; }
        h1, h2, h3, p { margin: 0; }
        h1 { font-size: 19px; color: #111827; }
        h2 { margin-bottom: 7px; font-size: 12px; color: #111827; }
        h3 { font-size: 9px; }
        .muted { color: #64748b; }
        .small { font-size: 7px; }
        .header { border-bottom: 2px solid #4f46e5; padding-bottom: 11px; margin-bottom: 12px; }
        .eyebrow { color: #4f46e5; font-size: 7px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
        .period { margin-top: 4px; color: #475569; }
        .scope { float: right; padding: 5px 8px; background: #eef2ff; color: #3730a3; font-weight: bold; }
        .section { margin: 12px 0; page-break-inside: avoid; }
        .cards { width: 100%; border-collapse: separate; border-spacing: 4px; margin: -4px; }
        .card { width: 25%; padding: 7px; border: 1px solid #dbe2ea; background: #f8fafc; vertical-align: top; }
        .label { color: #64748b; font-size: 7px; font-weight: bold; text-transform: uppercase; }
        .value { margin-top: 3px; color: #111827; font-size: 14px; font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { padding: 5px; background: #f1f5f9; color: #475569; font-size: 7px; text-align: left; }
        table.data td { padding: 5px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .callout { padding: 7px 9px; background: #f8fafc; border-left: 3px solid #4f46e5; }
        .recommendation { padding: 7px 9px; background: #fffbeb; border-left: 3px solid #d97706; }
        .item { margin: 7px 0; padding: 7px; border: 1px solid #e2e8f0; page-break-inside: avoid; }
        .category { display: inline-block; margin: 2px 4px 2px 0; padding: 3px 5px; background: #f1f5f9; color: #334155; }
        .footer { position: fixed; bottom: -21px; left: 0; right: 0; padding-top: 5px; border-top: 1px solid #cbd5e1; color: #64748b; font-size: 7px; }
    </style>
</head>
<body>
    @php
        $reporting = $data['daily_reporting'];
        $attendance = $data['attendance'];
        $tasks = $data['tasks'];
        $employeeDetails = $data['scope']['employee'];
        $eligibleDays = $reporting['eligible_employee_days'];
        $punctualityDenominator = $attendance['present_days'] + $attendance['late_days'];
    @endphp
    <div class="header">
        <span class="scope">{{ $data['scope']['company'] }}</span>
        <div class="eyebrow">ARTSCI · HR Analytics</div>
        <h1>Individual Employee Report</h1>
        <p class="period">{{ ucfirst($data['period']['type']) }} · {{ $data['period']['start_date'] }} to {{ $data['period']['end_date'] }} · {{ $data['period']['timezone'] }}</p>
        <p style="margin-top:6px"><strong>{{ $employeeDetails['name'] }}</strong> · {{ $employeeDetails['employee_id'] }} · {{ $employee->department?->name ?? 'No department recorded' }}</p>
        <p class="muted small">Generated {{ now(config('app.timezone'))->format('d M Y, H:i') }}. Employee history and evaluator comments are restricted to authorized HR and Super Admin viewers.</p>
    </div>

    <section class="section">
        <h2>Period summary</h2>
        <table class="cards"><tr>
            <td class="card"><div class="label">Reporting compliance</div><div class="value">{{ $eligibleDays > 0 ? number_format($reporting['compliance_percentage'], 2).'%' : 'N/A' }}</div><div class="small muted">{{ $reporting['reports_submitted'] }} / {{ $eligibleDays }} eligible days</div></td>
            <td class="card"><div class="label">Attendance coverage</div><div class="value">{{ $attendance['scheduled_attendance_days'] > 0 ? number_format($attendance['coverage_percentage'], 2).'%' : 'N/A' }}</div><div class="small muted">{{ $attendance['recorded_attendance_days'] }} / {{ $attendance['scheduled_attendance_days'] }} scheduled days</div></td>
            <td class="card"><div class="label">Punctuality</div><div class="value">{{ $punctualityDenominator > 0 ? number_format($attendance['punctuality_percentage'], 2).'%' : 'N/A' }}</div><div class="small muted">{{ $attendance['present_days'] }} present · {{ $attendance['late_days'] }} late</div></td>
            <td class="card"><div class="label">Task assignments</div><div class="value">{{ $tasks['assignment_episodes_created'] }}</div><div class="small muted">{{ $tasks['completed_assignment_episodes'] }} completed · {{ $tasks['current_overdue_assignments'] }} currently overdue</div></td>
        </tr></table>
        <p class="muted small" style="margin-top:8px">Missing attendance records are coverage gaps, not confirmed absences. Evaluations show existing categories only; no performance score is calculated.</p>
    </section>

    <section class="section">
        <h2>Daily reporting history</h2>
        <table class="data"><thead><tr><th>Date</th><th>Status</th><th>Submitted</th><th>Timing</th></tr></thead><tbody>
        @php $reportsByDate = collect($reporting['employee_history'])->keyBy('report_date'); @endphp
        @foreach($reporting['trend'] as $day)
            @if($day['eligible_employee_days'] > 0)
                @php $report = $reportsByDate->get($day['date']); @endphp
                <tr><td>{{ \Carbon\Carbon::parse($day['date'])->format('D, M j') }}</td><td>{{ $report ? ucfirst($report['status']) : 'Not submitted' }}</td><td>{{ $report && $report['submitted_at'] ? $report['submitted_at']->format('M j, g:i A') : '—' }}</td><td>{{ $report ? ($report['submitted_late'] ? 'Late' : 'On time') : '—' }}</td></tr>
            @endif
        @endforeach
        @if($eligibleDays === 0)<tr><td colspan="4" class="muted">No eligible reporting days were available in this period.</td></tr>@endif
        </tbody></table>
    </section>

    <section class="section">
        <h2>Attendance and punctuality history</h2>
        <table class="data"><thead><tr><th>Date</th><th>Schedule</th><th>Record</th><th>Check-in</th></tr></thead><tbody>
        @php $attendanceByDate = collect($attendance['employee_history'])->keyBy('attendance_date'); @endphp
        @foreach($attendance['trend'] as $day)
            @if($day['scheduled_employee_days'] > 0)
                @php $record = $attendanceByDate->get($day['date']); @endphp
                <tr><td>{{ \Carbon\Carbon::parse($day['date'])->format('D, M j') }}</td><td>Scheduled</td><td>{{ $record ? ucfirst(str_replace('_', ' ', $record['status'])) : 'Missing' }}</td><td>{{ $record && $record['check_in_at'] ? $record['check_in_at']->format('g:i A') : '—' }}</td></tr>
            @endif
        @endforeach
        @if($attendance['scheduled_attendance_days'] === 0)<tr><td colspan="4" class="muted">No scheduled attendance days were available in this period.</td></tr>@endif
        </tbody></table>
        <p class="muted small" style="margin-top:5px">{{ $attendance['confirmed_absence_days'] }} explicit absent records · {{ $attendance['missing_attendance_records'] }} missing scheduled records.</p>
    </section>

    <section class="section">
        <h2>Task assignment and completion history</h2>
        @forelse($tasks['employee_history'] as $episode)
            <div class="item">
                <h3>{{ $episode['task_title'] ?? 'Task record unavailable' }} · {{ ucfirst(str_replace('_', ' ', $episode['status'])) }}</h3>
                <p class="muted small">{{ ucfirst($episode['priority'] ?? 'normal') }} priority · Assigned {{ $episode['assigned_at']?->format('M j, Y g:i A') ?? 'date unavailable' }} · Completed {{ $episode['completed_at']?->format('M j, Y g:i A') ?? '—' }} · Ended {{ $episode['ended_at']?->format('M j, Y g:i A') ?? '—' }}</p>
                @if($episode['completion_notes'])<p style="margin-top:4px"><strong>Completion notes:</strong> {{ $episode['completion_notes'] }}</p>@endif
                @foreach($episode['updates'] as $update)<p style="margin-top:4px"><strong>{{ ucfirst($update['type']) }} · {{ $update['created_at']?->format('M j, Y g:i A') }}:</strong> {{ $update['body'] }}</p>@endforeach
                @foreach($episode['history'] as $history)<p class="muted small" style="margin-top:3px">{{ ucfirst(str_replace('_', ' ', $history['action'])) }} · {{ $history['actor_name'] }} · {{ $history['created_at']?->format('M j, Y g:i A') }}</p>@endforeach
            </div>
        @empty
            <p class="muted">No task assignment history is available for this period.</p>
        @endforelse
    </section>

    <section class="section">
        <h2>Performance evaluation categories</h2>
        <p class="muted small" style="margin-bottom:6px">Categorical values from existing evaluations. No synthetic score is generated.</p>
        @forelse($data['performance']['employee_history'] as $evaluation)
            <div class="item">
                <h3>Evaluation · {{ $evaluation['evaluation_date']->format('M j, Y') }} · Evaluator: {{ $evaluation['evaluator_name'] ?? 'Unavailable' }}</h3>
                <div style="margin-top:4px">@foreach($evaluation['categories'] as $category => $value)<span class="category">{{ ucwords(str_replace('_', ' ', $category)) }}: {{ $value ?: 'Not assessed' }}</span>@endforeach</div>
                @if($evaluation['comments'])<p style="margin-top:6px"><strong>Evaluator comments:</strong> {{ $evaluation['comments'] }}</p>@endif
            </div>
        @empty
            <p class="muted">No performance evaluations were recorded for this period.</p>
        @endforelse
    </section>

    <section class="section">
        <h2>Daily trend</h2>
        <table class="data"><thead><tr><th>Date</th><th>Eligible / submitted reports</th><th>Scheduled / recorded attendance</th><th>Present / late</th><th>Task assigned / completed</th><th>Evaluations</th></tr></thead><tbody>
        @foreach($reporting['trend'] as $index => $day)
            <tr><td>{{ \Carbon\Carbon::parse($day['date'])->format('D, M j') }}</td><td>{{ $day['eligible_employee_days'] }} / {{ $day['submitted'] }}</td><td>{{ $attendance['trend'][$index]['scheduled_employee_days'] }} / {{ $attendance['trend'][$index]['recorded_attendance_days'] }}</td><td>{{ $attendance['trend'][$index]['present_days'] }} / {{ $attendance['trend'][$index]['late_days'] }}</td><td>{{ $tasks['assignment_created_trend'][$index]['count'] ?? 0 }} / {{ $tasks['completion_trend'][$index]['count'] ?? 0 }}</td><td>{{ $data['performance']['trend'][$index]['evaluations'] ?? 0 }}</td></tr>
        @endforeach
        </tbody></table>
    </section>

    <section class="section"><h2>Management observations</h2><div class="callout">@foreach($insights['observations'] as $item)<p style="margin:3px 0">{{ $item }}</p>@endforeach</div></section>
    <section class="section"><h2>Suggested follow-up</h2><div class="recommendation">@foreach($insights['recommendations'] as $item)<p style="margin:3px 0">{{ $item }}</p>@endforeach</div></section>
    <div class="footer">Confidential individual HR analytics · {{ $employeeDetails['employee_id'] }} · {{ $data['period']['timezone'] }}</div>
</body>
</html>
