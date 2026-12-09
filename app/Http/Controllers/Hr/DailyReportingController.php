<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\DailyPerformanceEvaluation;
use App\Models\DailyPerformanceEvaluationCorrection;
use App\Models\DailyReport;
use App\Models\DailyReportException;
use App\Models\DailyReportExceptionHistory;
use App\Models\DailyReportReview;
use App\Models\Employee;
use App\Services\DailyReportingService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DailyReportingController extends Controller
{
    public function index(Request $request, DailyReportingService $dailyReporting)
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date'],
            'company' => ['nullable', Rule::in(['ARTSCI', 'AFC'])],
            'department_id' => ['nullable', 'integer', 'exists:hr_departments,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'submission_status' => ['nullable', Rule::in(['submitted', 'pending', 'late', 'excused', 'not_due'])],
            'review_status' => ['nullable', Rule::in(['unreviewed', 'approved', 'returned'])],
        ]);
        $date = $filters['date'] ?? null;
        $selectedDate = $date ? \Carbon\Carbon::parse($date)->toDateString() : now()->toDateString();

        $query = Employee::query()
            ->with(['department', 'position', 'user.staffProfile'])
            ->where('daily_reporting_required', true)
            ->where('employment_status', 'active')
            ->where(function ($query) use ($selectedDate) {
                $query->whereNull('employment_date')
                    ->orWhereDate('employment_date', '<=', $selectedDate);
            });

        if ($company = $filters['company'] ?? null) {
            $query->where('company', $company);
        }
        if ($departmentId = $filters['department_id'] ?? null) {
            $query->where('department_id', $departmentId);
        }
        if ($employeeId = $filters['employee_id'] ?? null) {
            $query->where('id', $employeeId);
        }

        $employeeRecords = $query->orderBy('company')->orderBy('first_name')->get();
        $deadlineDisplay = $dailyReporting->formattedDeadline();

        $employeeIds = $employeeRecords->pluck('id');
        $userIds = $employeeRecords->pluck('user_id')->filter()->unique();
        $attendanceByUser = AttendanceRecord::whereIn('user_id', $userIds)
            ->whereDate('attendance_date', $selectedDate)
            ->whereNotNull('check_in_at')
            ->get()
            ->keyBy('user_id');
        $reportsByEmployee = DailyReport::with(['reviews.reviewer', 'tasks'])
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('report_date', $selectedDate)
            ->get()
            ->keyBy('employee_id');
        $exceptionsByEmployee = DailyReportException::with(['history.actor'])
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('exception_date', $selectedDate)
            ->get()
            ->keyBy('employee_id');

        $rows = $employeeRecords->map(function (Employee $employee) use ($selectedDate, $dailyReporting, $attendanceByUser, $reportsByEmployee, $exceptionsByEmployee) {
            $profile = $employee->user?->staffProfile;
            $offDay = ($profile && $profile->isOffDay($selectedDate))
                || ! $dailyReporting->isWorkingDay($selectedDate);
            $exception = $exceptionsByEmployee->get($employee->id);
            $attendance = $attendanceByUser->get($employee->user_id);
            $report = $reportsByEmployee->get($employee->id);
            $reportLate = $report ? $dailyReporting->isReportLate($report) : false;

            if ($report) {
                $status = match ($report->status) {
                    'returned' => 'Returned for correction',
                    'approved' => 'Reviewed/approved',
                    default => $reportLate ? 'Submitted late' : 'Submitted',
                };
                if ($reportLate && in_array($report->status, ['returned', 'approved'], true)) {
                    $status .= ' · Submitted late';
                }
            } elseif ($exception) {
                $status = 'Excused';
            } elseif ($offDay || ! $attendance) {
                $status = 'Not yet due';
            } else {
                $isLate = $dailyReporting->isOverdue($selectedDate);
                $status = $isLate ? 'Pending — late overdue' : 'Pending';
            }

            return (object) [
                'employee' => $employee,
                'attendance' => $attendance,
                'report' => $report,
                'status' => $status,
                'exception' => $exception,
                'submittedLate' => $reportLate,
            ];
        });
        if ($submissionStatus = $filters['submission_status'] ?? null) {
            $rows = $rows->filter(function ($row) use ($submissionStatus) {
                return match ($submissionStatus) {
                    'submitted' => (bool) $row->report,
                    'pending' => ! $row->report && str_starts_with($row->status, 'Pending'),
                    'late' => $row->submittedLate || str_starts_with($row->status, 'Pending — late'),
                    'excused' => $row->status === 'Excused',
                    'not_due' => $row->status === 'Not yet due',
                    default => true,
                };
            })->values();
        }
        if ($reviewStatus = $filters['review_status'] ?? null) {
            $rows = $rows->filter(function ($row) use ($reviewStatus) {
                return match ($reviewStatus) {
                    'approved' => $row->report?->status === 'approved',
                    'returned' => $row->report?->status === 'returned',
                    'unreviewed' => $row->report && ! in_array($row->report->status, ['approved', 'returned'], true),
                    default => true,
                };
            })->values();
        }
        $page = LengthAwarePaginator::resolveCurrentPage();
        $employees = new LengthAwarePaginator(
            $rows->forPage($page, 20)->values(),
            $rows->count(),
            20,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $departments = \App\Models\HrDepartment::where('is_active', true)->orderBy('name')->get();
        $employeeOptions = Employee::where('daily_reporting_required', true)->orderBy('first_name')->get();

        return view('admin.hr.daily-reports.index', compact(
            'employees', 'selectedDate', 'departments', 'employeeOptions', 'deadlineDisplay'
        ));
    }

    public function show(DailyReport $report, DailyReportingService $dailyReporting)
    {
        $report->load(['employee.department', 'employee.position', 'employee.user.staffProfile', 'tasks', 'reviews.reviewer', 'user']);
        $evaluations = DailyPerformanceEvaluation::with(['evaluator', 'corrections.correctingUser'])
            ->where('employee_id', $report->employee_id)
            ->latest('evaluated_at')
            ->limit(20)
            ->get();
        $punctualitySuggestion = $this->punctualitySuggestion($report->employee, $report->report_date->toDateString());

        $reportLate = $dailyReporting->isReportLate($report);

        return view('admin.hr.daily-reports.show', compact('report', 'evaluations', 'reportLate', 'punctualitySuggestion'));
    }

    public function review(Request $request, DailyReport $report)
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'returned'])],
            'comments' => ['nullable', 'required_if:decision,returned', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($report, $validated, $request) {
            DailyReportReview::create([
                'daily_report_id' => $report->id,
                'reviewer_user_id' => $request->user()->id,
                'decision' => $validated['decision'],
                'comments' => $validated['comments'] ?? null,
                'reviewed_at' => now(),
            ]);
            $report->update(['status' => $validated['decision']]);
        });

        return back()->with('success', 'Report review saved. Previous review history is preserved.');
    }

    public function excuse(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'exception_date' => ['required', 'date'],
            'exception_type' => ['required', Rule::in(['approved_leave', 'off_day', 'authorized_exception', 'closed'])],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($validated, $request) {
            $exception = DailyReportException::where('employee_id', $validated['employee_id'])
                ->whereDate('exception_date', $validated['exception_date'])
                ->lockForUpdate()
                ->first();

            $previousType = $exception?->exception_type;
            $previousReason = $exception?->reason;
            $action = $exception ? 'updated' : 'created';
            $attributes = [
                'employee_id' => $validated['employee_id'],
                'exception_date' => $validated['exception_date'],
                'exception_type' => $validated['exception_type'],
                'reason' => $validated['reason'],
                'recorded_by' => $request->user()->id,
            ];

            if ($exception) {
                $exception->update($attributes);
            } else {
                $exception = DailyReportException::create($attributes);
            }

            DailyReportExceptionHistory::create([
                'daily_report_exception_id' => $exception->id,
                'employee_id' => $validated['employee_id'],
                'exception_date' => $validated['exception_date'],
                'previous_exception_type' => $previousType,
                'previous_reason' => $previousReason,
                'new_exception_type' => $validated['exception_type'],
                'new_reason' => $validated['reason'],
                'actor_user_id' => $request->user()->id,
                'actor_name' => $request->user()->name,
                'action' => $action,
                'recorded_at' => now(),
            ]);
        });

        return back()->with('success', 'Report exception saved. Previous decisions remain in the audit history.');
    }

    public function evaluationForm(Request $request, Employee $employee)
    {
        $validated = $request->validate(['evaluation_date' => ['nullable', 'date']]);
        $evaluationDate = isset($validated['evaluation_date'])
            ? \Carbon\Carbon::parse($validated['evaluation_date'])->toDateString()
            : now()->toDateString();
        $employee->loadMissing('user');
        $report = DailyReport::query()
            ->where('employee_id', $employee->id)
            ->whereDate('report_date', $evaluationDate)
            ->first();
        $evaluation = DailyPerformanceEvaluation::with('evaluator')
            ->where('employee_id', $employee->id)
            ->whereDate('evaluation_date', $evaluationDate)
            ->latest('evaluated_at')
            ->first();
        $attendance = $employee->user_id
            ? AttendanceRecord::query()->where('user_id', $employee->user_id)->whereDate('attendance_date', $evaluationDate)->first()
            : null;
        $punctualitySuggestion = $this->punctualitySuggestion($employee, $evaluationDate);

        return view('admin.hr.daily-reports.evaluate', compact(
            'employee', 'evaluationDate', 'report', 'evaluation', 'attendance', 'punctualitySuggestion'
        ));
    }

    public function evaluate(Request $request, Employee $employee)
    {
        $labels = ['Excellent', 'Good', 'Satisfactory', 'Needs Improvement', 'Poor', 'Not Applicable'];
        $validated = $request->validate([
            'evaluation_date' => ['required', 'date'],
            'daily_report_id' => ['nullable', 'integer', 'exists:daily_reports,id'],
            'dressing_appearance' => ['nullable', Rule::in($labels)],
            'professional_conduct' => ['nullable', Rule::in($labels)],
            'teamwork' => ['nullable', Rule::in($labels)],
            'communication' => ['nullable', Rule::in($labels)],
            'productivity' => ['nullable', Rule::in($labels)],
            'initiative' => ['nullable', Rule::in($labels)],
            'quality_of_work' => ['nullable', Rule::in($labels)],
            'punctuality' => ['nullable', Rule::in($labels)],
            'comments' => ['nullable', 'string', 'max:5000'],
        ]);

        if (! empty($validated['daily_report_id'])) {
            $related = DailyReport::findOrFail($validated['daily_report_id']);
            abort_if($related->employee_id !== $employee->id, 422, 'The related report does not belong to this employee.');
            abort_if(
                $related->report_date->toDateString() !== \Carbon\Carbon::parse($validated['evaluation_date'])->toDateString(),
                422,
                'The related report date must match the evaluation date.'
            );
        } else {
            $validated['daily_report_id'] = DailyReport::query()
                ->where('employee_id', $employee->id)
                ->whereDate('report_date', $validated['evaluation_date'])
                ->value('id');
        }

        DB::transaction(function () use ($employee, $validated, $request) {
            // Lock the employee row so concurrent HR submissions cannot create duplicate daily evaluations.
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $alreadyEvaluated = DailyPerformanceEvaluation::query()
                ->where('employee_id', $employee->id)
                ->whereDate('evaluation_date', $validated['evaluation_date'])
                ->lockForUpdate()
                ->exists();

            if ($alreadyEvaluated) {
                throw ValidationException::withMessages([
                    'evaluation_date' => 'An evaluation already exists for this employee and date. Existing evaluation history was preserved.',
                ]);
            }

            DailyPerformanceEvaluation::create([
                ...$validated,
                'employee_id' => $employee->id,
                'evaluating_user_id' => $request->user()->id,
                'evaluated_at' => now(),
            ]);
        });

        return back()->with('success', 'Performance evaluation saved to the employee history.');
    }

    public function correctEvaluationForm(Employee $employee, DailyPerformanceEvaluation $evaluation)
    {
        abort_if($evaluation->employee_id !== $employee->id, 404);

        $evaluation->load(['evaluator', 'corrections.correctingUser']);

        return view('admin.hr.daily-reports.correct-evaluation', compact('employee', 'evaluation'));
    }

    public function correctEvaluation(Request $request, Employee $employee, DailyPerformanceEvaluation $evaluation)
    {
        abort_if($evaluation->employee_id !== $employee->id, 404);

        $ratings = ['Excellent', 'Good', 'Satisfactory', 'Needs Improvement', 'Poor', 'Not Applicable'];
        $fields = [
            'dressing_appearance', 'professional_conduct', 'teamwork', 'communication',
            'productivity', 'initiative', 'quality_of_work', 'punctuality', 'comments',
        ];
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'dressing_appearance' => ['nullable', Rule::in($ratings)],
            'professional_conduct' => ['nullable', Rule::in($ratings)],
            'teamwork' => ['nullable', Rule::in($ratings)],
            'communication' => ['nullable', Rule::in($ratings)],
            'productivity' => ['nullable', Rule::in($ratings)],
            'initiative' => ['nullable', Rule::in($ratings)],
            'quality_of_work' => ['nullable', Rule::in($ratings)],
            'punctuality' => ['nullable', Rule::in($ratings)],
            'comments' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($employee, $evaluation, $validated, $fields, $request) {
            $lockedEvaluation = DailyPerformanceEvaluation::query()
                ->whereKey($evaluation->id)
                ->where('employee_id', $employee->id)
                ->lockForUpdate()
                ->firstOrFail();

            $originalValues = collect($fields)
                ->mapWithKeys(fn (string $field) => [$field => $lockedEvaluation->getAttribute($field)])
                ->all();
            $submittedValues = array_intersect_key($validated, array_flip($fields));
            $updatedValues = array_merge($originalValues, $submittedValues);

            if ($updatedValues === $originalValues) {
                throw ValidationException::withMessages([
                    'reason' => 'Change at least one evaluation value before recording a correction.',
                ]);
            }

            $lockedEvaluation->forceFill($submittedValues)->save();

            DailyPerformanceEvaluationCorrection::create([
                'evaluation_id' => $lockedEvaluation->id,
                'employee_id' => $employee->id,
                'original_values' => $originalValues,
                'updated_values' => $updatedValues,
                'reason' => $validated['reason'],
                'correcting_user_id' => $request->user()->id,
                'correcting_user_name' => $request->user()->name,
                'corrected_at' => now(),
            ]);
        });

        return back()->with('success', 'Evaluation correction saved. The previous values and correction details remain in the audit history.');
    }

    private function punctualitySuggestion(Employee $employee, string $evaluationDate): ?string
    {
        if (! $employee->user_id) {
            return null;
        }

        $attendance = AttendanceRecord::query()
            ->where('user_id', $employee->user_id)
            ->whereDate('attendance_date', $evaluationDate)
            ->first();

        if (! $attendance?->check_in_at) {
            return null;
        }

        return $attendance->isLate() ? 'Needs Improvement' : 'Good';
    }

    public function history(Employee $employee, DailyReportingService $dailyReporting)
    {
        $reports = DailyReport::with(['reviews.reviewer', 'tasks'])
            ->where('employee_id', $employee->id)
            ->orderByDesc('report_date')
            ->paginate(20, ['*'], 'reports_page');
        $reports->getCollection()->each(function (DailyReport $report) use ($dailyReporting) {
            $report->setAttribute('late_at_submission', $dailyReporting->isReportLate($report));
        });
        $evaluations = DailyPerformanceEvaluation::with(['evaluator', 'corrections.correctingUser'])
            ->where('employee_id', $employee->id)
            ->latest('evaluated_at')
            ->paginate(20, ['*'], 'evaluations_page');

        return view('admin.hr.daily-reports.history', compact('employee', 'reports', 'evaluations'));
    }
}
