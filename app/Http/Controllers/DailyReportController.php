<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\DailyReport;
use App\Models\DailyReportException;
use App\Models\DailyReportTask;
use App\Models\Employee;
use App\Models\User;
use App\Services\DailyReportingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DailyReportController extends Controller
{
    public function index(Request $request, DailyReportingService $dailyReporting)
    {
        $user = $request->user();
        $employee = $user->hrEmployee()->first();

        abort_if(! $employee, 403, 'No HR employee record is linked to this account.');

        $today = now()->toDateString();
        $todayRecord = AttendanceRecord::where('user_id', $user->id)
            ->whereDate('attendance_date', $today)
            ->whereNotNull('check_in_at')
            ->first();
        $todayReport = DailyReport::where('employee_id', $employee->id)
            ->whereDate('report_date', $today)
            ->first();
        if ($todayReport) {
            $todayReport->setAttribute('late_at_submission', $dailyReporting->isReportLate($todayReport));
        }

        $previousReports = DailyReport::with(['reviews.reviewer', 'tasks'])
            ->where('employee_id', $employee->id)
            ->whereDate('report_date', '<=', now()->toDateString())
            ->orderByDesc('report_date')
            ->paginate(10);
        $previousReports->getCollection()->each(function (DailyReport $report) use ($dailyReporting) {
            $report->setAttribute('late_at_submission', $dailyReporting->isReportLate($report));
        });

        $missingDates = $this->missingDates($employee, $user, $dailyReporting);
        $deadlineDisplay = $dailyReporting->formattedDeadline();

        return view('staff.daily-reports.index', compact(
            'employee', 'todayRecord', 'todayReport', 'previousReports', 'missingDates', 'deadlineDisplay'
        ));
    }

    public function store(Request $request, DailyReportingService $dailyReporting)
    {
        $employee = $request->user()->hrEmployee()->first();
        abort_if(! $employee || ! $employee->daily_reporting_required, 403, 'Daily reporting is not required for this employee.');

        $validated = $request->validate([
            'report_date' => ['required', 'date', 'before_or_equal:today'],
            'work_completed' => ['nullable', 'string', 'max:10000'],
            'progress' => ['nullable', 'string', 'max:10000'],
            'outstanding_work' => ['nullable', 'string', 'max:10000'],
            'challenges' => ['nullable', 'string', 'max:10000'],
            'support_required' => ['nullable', 'string', 'max:10000'],
            'next_day_plans' => ['nullable', 'string', 'max:10000'],
            'additional_notes' => ['nullable', 'string', 'max:10000'],
            'tasks' => ['sometimes', 'array', 'max:30'],
            'tasks.*.description' => ['required_with:tasks', 'string', 'max:2000'],
            'tasks.*.status' => ['required_with:tasks', Rule::in(['not_started', 'in_progress', 'completed', 'blocked'])],
            'tasks.*.progress_details' => ['nullable', 'string', 'max:3000'],
        ]);
        $reportContent = [
            'work_completed', 'progress', 'outstanding_work', 'challenges',
            'support_required', 'next_day_plans', 'additional_notes',
        ];
        if (! collect($reportContent)->contains(fn (string $field): bool => filled($validated[$field] ?? null))
            && empty($validated['tasks'])) {
            throw ValidationException::withMessages([
                'work_completed' => 'Add at least one report detail or task before submitting.',
            ]);
        }

        $reportDate = Carbon::parse($validated['report_date'])->toDateString();
        $attendance = AttendanceRecord::where('user_id', $request->user()->id)
            ->whereDate('attendance_date', $reportDate)
            ->whereNotNull('check_in_at')
            ->first();

        abort_unless($attendance, 422, 'A report cannot be submitted because a successful check-in was not recorded for this date.');

        $submittedAt = Carbon::now(config('app.timezone'));
        $submittedLate = $dailyReporting->isLate($reportDate, $submittedAt);

        $report = DB::transaction(function () use ($employee, $request, $validated, $reportDate, $submittedLate, $submittedAt) {
            $report = DailyReport::where('employee_id', $employee->id)
                ->whereDate('report_date', $reportDate)
                ->lockForUpdate()
                ->first();

            $values = collect($validated)->except(['tasks', 'report_date'])->merge([
                'employee_id' => $employee->id,
                'user_id' => $request->user()->id,
                'report_date' => $reportDate,
                'status' => 'submitted',
            ]);

            if ($report) {
                abort_if($report->user_id !== $request->user()->id, 403, 'This report belongs to another account.');
                abort_if(
                    in_array($report->status, ['approved', 'closed'], true),
                    403,
                    'Approved or closed reports can only be edited after HR returns them for correction.'
                );
                $report->update($values->all());
            } else {
                $values->put('submitted_late', $submittedLate);
                $values->put('submitted_at', $submittedAt);
                $report = DailyReport::create($values->all());
            }

            $report->tasks()->delete();
            foreach ($validated['tasks'] ?? [] as $task) {
                DailyReportTask::create([
                    'daily_report_id' => $report->id,
                    'task_description' => $task['description'],
                    'status' => $task['status'],
                    'progress_details' => $task['progress_details'] ?? null,
                ]);
            }

            return $report;
        });

        return redirect()->route('staff.daily-reports.index')
            ->with('success', 'Daily report saved successfully.');
    }

    protected function missingDates(Employee $employee, User $user, DailyReportingService $dailyReporting): array
    {
        $dates = [];
        $profile = $user->staffProfile;

        $attendanceRecords = AttendanceRecord::where('user_id', $user->id)
            ->whereNotNull('check_in_at')
            ->whereDate('attendance_date', '<', now()->toDateString())
            ->orderByDesc('attendance_date')
            ->limit(30)
            ->get();

        foreach ($attendanceRecords as $attendance) {
            $date = Carbon::parse($attendance->attendance_date);
            $dateString = $date->toDateString();
            if (($profile && $profile->isOffDay($date)) || ! $dailyReporting->isWorkingDay($dateString)) {
                continue;
            }
            if (DailyReportException::where('employee_id', $employee->id)->whereDate('exception_date', $dateString)->exists()) {
                continue;
            }
            $hasReport = DailyReport::where('employee_id', $employee->id)
                ->whereDate('report_date', $dateString)
                ->exists();

            if (! $hasReport) {
                $dates[] = $dateString;
            }
        }

        return $dates;
    }
}
