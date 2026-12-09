<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\DailyPerformanceEvaluation;
use App\Models\DailyReport;
use App\Models\DailyReportException;
use App\Models\Employee;
use App\Models\EmployeeTaskAssignment;
use App\Models\EmployeeTaskHistory;
use App\Models\HrDepartment;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection as SupportCollection;

class HrAnalyticsService
{
    public const COMPANIES = ['ARTSCI', 'AFC'];

    private const EVALUATION_FIELDS = [
        'dressing_appearance',
        'professional_conduct',
        'teamwork',
        'communication',
        'productivity',
        'initiative',
        'quality_of_work',
        'punctuality',
    ];

    public function __construct(private readonly DailyReportingService $dailyReporting) {}

    /** @return array<string, mixed> */
    public function weekly(
        User $actor,
        ?string $company,
        ?int $departmentId = null,
        ?int $employeeId = null,
        DateTimeInterface|string|null $date = null
    ): array {
        $anchor = $this->parseDate($date);
        $start = $anchor->startOfWeek(Carbon::MONDAY);
        $period = $this->makePeriod('weekly', $start, $start->addDays(6));

        return $this->generate($actor, $company, $departmentId, $employeeId, $period);
    }

    /** @return array<string, mixed> */
    public function monthly(
        User $actor,
        ?string $company,
        ?int $departmentId = null,
        ?int $employeeId = null,
        DateTimeInterface|string|null $date = null
    ): array {
        $anchor = $this->parseDate($date);
        $start = $anchor->startOfMonth();
        $period = $this->makePeriod('monthly', $start, $start->endOfMonth());

        return $this->generate($actor, $company, $departmentId, $employeeId, $period);
    }

    /** @param array<string, mixed> $period
     *  @return array<string, mixed>
     */
    private function generate(
        User $actor,
        ?string $company,
        ?int $departmentId,
        ?int $employeeId,
        array $period
    ): array {
        $scope = $this->resolveScope($actor, $company, $departmentId, $employeeId);
        $employees = $this->employeesForScope($scope);
        $employeeIds = $employees->pluck('id')->all();
        $userIds = $employees->pluck('user_id')->filter()->unique()->values()->all();
        $dates = $period['dates'];
        $firstDate = $period['start_date'];
        $lastDate = $period['end_date'];
        $dailyReports = $employeeIds === [] ? collect() : DailyReport::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('report_date', [$firstDate, $lastDate])
            ->get(['id', 'employee_id', 'report_date', 'status', 'submitted_late', 'submitted_at'])
            ->keyBy(fn (DailyReport $report) => $this->employeeDateKey($report->employee_id, $report->report_date->toDateString()));

        $exceptions = $employeeIds === [] ? collect() : DailyReportException::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('exception_date', [$firstDate, $lastDate])
            ->get(['employee_id', 'exception_date'])
            ->mapWithKeys(fn (DailyReportException $exception) => [
                $this->employeeDateKey($exception->employee_id, $exception->exception_date->toDateString()) => true,
            ]);

        $attendanceByUserDate = $userIds === [] ? collect() : AttendanceRecord::query()
            ->whereIn('user_id', $userIds)
            ->whereBetween('attendance_date', [$firstDate, $lastDate])
            ->get(['user_id', 'attendance_date', 'check_in_at', 'status'])
            ->keyBy(fn (AttendanceRecord $record) => $this->employeeDateKey($record->user_id, $record->attendance_date->toDateString()));

        $isIndividual = $scope['employee'] !== null;
        $reporting = $this->reportingMetrics($employees, $dates, $dailyReports, $exceptions, $isIndividual);
        $attendance = $this->attendanceMetrics($employees, $dates, $attendanceByUserDate, $exceptions, $isIndividual);
        $performance = $this->performanceMetrics($employeeIds, $period, $isIndividual);
        $tasks = $this->taskMetrics($employeeIds, $period, $employeeId !== null);

        $previousPeriod = $this->previousPeriod($period);
        $comparison = $this->comparisonMetrics(
            $reporting,
            $attendance,
            $performance,
            $tasks,
            $scope,
            $previousPeriod
        );

        return [
            'scope' => [
                'company' => $scope['company'],
                'company_mode' => $scope['company'] === null ? 'combined' : 'single',
                'department_id' => $scope['department']?->id,
                'department_name' => $scope['department']?->name,
                'employee_id' => $scope['employee']?->id,
                'employee' => $scope['employee'] ? $this->employeeSummary($scope['employee']) : null,
                'employee_count' => $employees->count(),
                'active_employee_count' => $employees->where('employment_status', 'active')->count(),
            ],
            'period' => collect($period)->except(['dates', 'start_at_utc', 'end_exclusive_at_utc'])->all(),
            'definitions' => [
                'reporting_denominator' => 'Eligible employee workdays: active employees required to report, on configured reporting weekdays, after employment start, excluding personal off-days and recorded HR exceptions.',
                'attendance_denominator' => 'Scheduled attendance days for active linked employees after employment start, on globally configured working days, excluding personal off-days and current HR exception records. Shifts and custom resumption times affect arrival-time rules, not scheduled weekdays. Missing records are coverage gaps, not confirmed absences.',
                'punctuality' => 'Recorded present/on-time days divided by recorded present plus late days; missing, off-day, and other attendance statuses are excluded.',
                'confirmed_absences' => 'Attendance records explicitly marked absent. Days without an attendance record are reported as missing coverage, not absence.',
                'completed_assignments' => 'Assignment episodes whose completed_at timestamp falls inside the selected period.',
                'cancelled_assignments' => 'Assignment episodes with cancelled status and ended_at timestamp inside the selected period, including episodes ended during reassignment.',
                'overdue_assignments' => 'Current open assignments with pending, acknowledged, or in-progress status and a past due date. Historical overdue values are not reconstructed.',
                'evaluation_values' => 'Existing categorical values are reported as distributions. Not Applicable and unassessed values are kept separate; no score is calculated.',
            ],
            'daily_reporting' => $reporting,
            'attendance' => $attendance,
            'performance' => $performance,
            'tasks' => $tasks,
            'comparison' => $comparison,
        ];
    }

    /** @return array{company: ?string, department: ?HrDepartment, employee: ?Employee} */
    private function resolveScope(User $actor, ?string $company, ?int $departmentId, ?int $employeeId): array
    {
        abort_unless($actor->isHr() || $actor->isSuperAdmin(), 403, 'HR analytics is restricted to HR and Super Admin.');
        abort_if($company !== null && ! in_array($company, self::COMPANIES, true), 422, 'Select ARTSCI, AFC, or an authorized combined scope.');

        if ($actor->isHr() && $company === null) {
            abort(403, 'HR users must select ARTSCI or AFC. Combined-company analytics are restricted to Super Admin.');
        }
        if (($departmentId !== null || $employeeId !== null) && $company === null) {
            abort(422, 'Select a company before filtering by department or employee.');
        }

        $department = null;
        if ($departmentId !== null) {
            $department = HrDepartment::query()->findOrFail($departmentId);
            abort_if($department->company !== $company, 404);
        }

        $employee = null;
        if ($employeeId !== null) {
            $employee = Employee::query()->findOrFail($employeeId);
            abort_if($employee->company !== $company, 404);
            abort_if($department && $employee->department_id !== $department->id, 404);
        }

        return compact('company', 'department', 'employee');
    }

    /**
     * @param array{company: ?string, department: ?HrDepartment, employee: ?Employee} $scope
     * @return EloquentCollection<int, Employee>
     */
    private function employeesForScope(array $scope): EloquentCollection
    {
        return Employee::query()
            ->with(['user:id', 'user.staffProfile:id,user_id,off_days'])
            ->when($scope['company'] !== null, fn (Builder $query) => $query->where('company', $scope['company']))
            ->when($scope['department'], fn (Builder $query) => $query->where('department_id', $scope['department']->id))
            ->when($scope['employee'], fn (Builder $query) => $query->whereKey($scope['employee']->id))
            ->orderBy('id')
            ->get(['id', 'user_id', 'employee_id', 'company', 'first_name', 'middle_name', 'last_name', 'department_id', 'employment_status', 'employment_date', 'daily_reporting_required']);
    }

    /**
     * @param EloquentCollection<int, Employee> $employees
     * @param list<string> $dates
     * @param EloquentCollection<string, DailyReport> $reports
     * @param SupportCollection<string, bool> $exceptions
     * @return array<string, mixed>
     */
    private function reportingMetrics($employees, array $dates, $reports, $exceptions, bool $individual = false): array
    {
        $eligible = 0;
        $submitted = 0;
        $late = 0;
        $statuses = [];
        $trend = [];
        $employeeReports = [];

        foreach ($dates as $date) {
            $dayEligible = 0;
            $daySubmitted = 0;
            $dayLate = 0;
            $dayStatuses = [];

            foreach ($employees as $employee) {
                if (! $this->reportingEligible($employee, $date)) {
                    continue;
                }
                $key = $this->employeeDateKey($employee->id, $date);
                if ($exceptions->has($key)) {
                    continue;
                }

                $eligible++;
                $dayEligible++;
                $report = $reports->get($key);
                if (! $report) {
                    continue;
                }

                $submitted++;
                $daySubmitted++;
                if ($report->submitted_late) {
                    $late++;
                    $dayLate++;
                }
                $status = (string) $report->status;
                $statuses[$status] = ($statuses[$status] ?? 0) + 1;
                $dayStatuses[$status] = ($dayStatuses[$status] ?? 0) + 1;
                if ($individual) {
                    $employeeReports[] = [
                        'employee_id' => $employee->id,
                        'report_date' => $date,
                        'status' => $status,
                        'submitted_late' => (bool) $report->submitted_late,
                        'submitted_at' => $report->submitted_at,
                    ];
                }
            }

            $trend[] = [
                'date' => $date,
                'eligible_employee_days' => $dayEligible,
                'submitted' => $daySubmitted,
                'not_submitted' => $dayEligible - $daySubmitted,
                'late_submissions' => $dayLate,
                'statuses' => $dayStatuses,
            ];
        }

        $notSubmitted = $eligible - $submitted;
        $awaitingReview = $statuses['submitted'] ?? 0;

        return [
            'eligible_employee_days' => $eligible,
            'reports_submitted' => $submitted,
            'reports_not_submitted' => $notSubmitted,
            'compliance_percentage' => $eligible > 0 ? round(($submitted / $eligible) * 100, 2) : 0.0,
            'late_submissions' => $late,
            'awaiting_hr_review' => $awaitingReview,
            'approved' => $statuses['approved'] ?? 0,
            'returned' => $statuses['returned'] ?? 0,
            'other_statuses' => collect($statuses)->except(['submitted', 'approved', 'returned'])->all(),
            'status_counts' => $statuses,
            'trend' => $trend,
            'employee_history' => $employeeReports,
        ];
    }

    private function reportingEligible(Employee $employee, string $date): bool
    {
        if (! $employee->daily_reporting_required || $employee->employment_status !== 'active') {
            return false;
        }
        if ($employee->employment_date && $employee->employment_date->toDateString() > $date) {
            return false;
        }
        if (! $this->dailyReporting->isWorkingDay($date)) {
            return false;
        }
        $offDays = $employee->user?->staffProfile;

        return ! ($offDays && $offDays->isOffDay(Carbon::parse($date, $this->timezone())));
    }

    /**
     * @param EloquentCollection<int, Employee> $employees
     * @param list<string> $dates
     * @param EloquentCollection<string, AttendanceRecord> $attendanceByUserDate
     * @param SupportCollection<string, bool> $exceptions Current effective DailyReportException rows keyed by employee and date.
     * @return array<string, mixed>
     */
    private function attendanceMetrics($employees, array $dates, $attendanceByUserDate, $exceptions, bool $individual = false): array
    {
        $scheduled = 0;
        $recorded = 0;
        $present = 0;
        $late = 0;
        $confirmedAbsences = 0;
        $missing = 0;
        $otherStatuses = [];
        $trend = [];
        $employeeHistory = [];

        foreach ($dates as $date) {
            $dayScheduled = 0;
            $dayRecorded = 0;
            $dayPresent = 0;
            $dayLate = 0;
            $dayAbsent = 0;
            $dayMissing = 0;
            $dayOtherStatuses = [];

            foreach ($employees as $employee) {
                if ($employee->employment_status !== 'active' || ! $employee->user_id) {
                    continue;
                }
                if ($employee->employment_date && $employee->employment_date->toDateString() > $date) {
                    continue;
                }
                if (! $this->dailyReporting->isWorkingDay($date)) {
                    continue;
                }
                if ($exceptions->has($this->employeeDateKey($employee->id, $date))) {
                    continue;
                }
                $profile = $employee->user?->staffProfile;
                if ($profile && $profile->isOffDay(Carbon::parse($date, $this->timezone()))) {
                    continue;
                }

                $scheduled++;
                $dayScheduled++;
                $attendance = $attendanceByUserDate->get($this->employeeDateKey($employee->user_id, $date));
                if (! $attendance) {
                    $missing++;
                    $dayMissing++;
                    continue;
                }

                $recorded++;
                $dayRecorded++;
                if ($attendance->status === 'late') {
                    $late++;
                    $dayLate++;
                } elseif ($attendance->status === 'present') {
                    $present++;
                    $dayPresent++;
                } elseif ($attendance->status === 'absent') {
                    $confirmedAbsences++;
                    $dayAbsent++;
                } else {
                    $otherStatuses[$attendance->status] = ($otherStatuses[$attendance->status] ?? 0) + 1;
                    $dayOtherStatuses[$attendance->status] = ($dayOtherStatuses[$attendance->status] ?? 0) + 1;
                }
                if ($individual) {
                    $employeeHistory[] = [
                        'employee_id' => $employee->id,
                        'attendance_date' => $date,
                        'status' => $attendance->status,
                        'check_in_at' => $attendance->check_in_at,
                    ];
                }
            }

            $trend[] = [
                'date' => $date,
                'scheduled_employee_days' => $dayScheduled,
                'recorded_attendance_days' => $dayRecorded,
                'present_days' => $dayPresent,
                'late_days' => $dayLate,
                'confirmed_absence_days' => $dayAbsent,
                'missing_records' => $dayMissing,
                'other_statuses' => $dayOtherStatuses,
            ];
        }

        $punctualityDenominator = $present + $late;

        return [
            'scheduled_attendance_days' => $scheduled,
            'recorded_attendance_days' => $recorded,
            'present_days' => $present,
            'late_days' => $late,
            'confirmed_absence_days' => $confirmedAbsences,
            'other_recorded_statuses' => $otherStatuses,
            'punctuality_percentage' => $punctualityDenominator > 0 ? round(($present / $punctualityDenominator) * 100, 2) : 0.0,
            'coverage_percentage' => $scheduled > 0 ? round(($recorded / $scheduled) * 100, 2) : 0.0,
            'missing_attendance_records' => $missing,
            'trend' => $trend,
            'employee_history' => $employeeHistory,
        ];
    }

    /** @return array<string, mixed> */
    private function performanceMetrics(array $employeeIds, array $period, bool $individual = false): array
    {
        $evaluations = $employeeIds === [] ? collect() : DailyPerformanceEvaluation::query()
            ->with('evaluator:id,name')
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('evaluation_date', [$period['start_date'], $period['end_date']])
            ->orderBy('evaluation_date')
            ->orderBy('id')
            ->get(['id', 'employee_id', 'evaluating_user_id', 'evaluation_date', ...self::EVALUATION_FIELDS, 'comments']);

        $distributions = [];
        foreach (self::EVALUATION_FIELDS as $field) {
            $counts = ['Excellent' => 0, 'Good' => 0, 'Satisfactory' => 0, 'Needs Improvement' => 0, 'Poor' => 0];
            $notApplicable = 0;
            $notAssessed = 0;
            $other = [];
            foreach ($evaluations as $evaluation) {
                $value = $evaluation->{$field};
                if ($value === null || $value === '') {
                    $notAssessed++;
                } elseif ($value === 'Not Applicable') {
                    $notApplicable++;
                } elseif (array_key_exists($value, $counts)) {
                    $counts[$value]++;
                } else {
                    $other[$value] = ($other[$value] ?? 0) + 1;
                }
            }
            $distributions[$field] = [
                'outcomes' => $counts,
                'not_applicable' => $notApplicable,
                'not_assessed' => $notAssessed,
                'other_values' => $other,
            ];
        }

        $countsByDate = $evaluations->groupBy(fn (DailyPerformanceEvaluation $evaluation) => $evaluation->evaluation_date->toDateString());
        $trend = collect($period['dates'])->map(fn (string $date) => [
            'date' => $date,
            'evaluations' => $countsByDate->get($date, collect())->count(),
        ])->all();

        return [
            'evaluation_count' => $evaluations->count(),
            'distributions' => $distributions,
            'trend' => $trend,
            'employee_history' => $individual ? $evaluations->map(fn (DailyPerformanceEvaluation $evaluation) => [
                'id' => $evaluation->id,
                'employee_id' => $evaluation->employee_id,
                'evaluation_date' => $evaluation->evaluation_date,
                'evaluator_name' => $evaluation->evaluator?->name,
                'categories' => collect(self::EVALUATION_FIELDS)->mapWithKeys(fn (string $field) => [$field => $evaluation->{$field}])->all(),
                'comments' => $evaluation->comments,
            ])->all() : [],
        ];
    }

    /** @return array<string, mixed> */
    private function taskMetrics(array $employeeIds, array $period, bool $individual): array
    {
        $episodeQuery = EmployeeTaskAssignment::query()->whereIn('employee_id', $employeeIds);
        $createdEpisodes = (clone $episodeQuery)->where('assigned_at', '>=', $period['start_at_utc'])
            ->where('assigned_at', '<', $period['end_exclusive_at_utc']);
        $completedEpisodes = (clone $episodeQuery)->where('status', 'completed')
            ->where('completed_at', '>=', $period['start_at_utc'])
            ->where('completed_at', '<', $period['end_exclusive_at_utc']);
        $cancelledEpisodes = (clone $episodeQuery)->where('status', 'cancelled')
            ->whereNotNull('ended_at')
            ->where('ended_at', '>=', $period['start_at_utc'])
            ->where('ended_at', '<', $period['end_exclusive_at_utc']);

        $createdEpisodeCount = (clone $createdEpisodes)->count();
        $completedEpisodeCount = (clone $completedEpisodes)->count();
        $cancelledEpisodeCount = (clone $cancelledEpisodes)->count();
        $uniqueTasks = (clone $createdEpisodes)->distinct()->count('employee_task_id');
        $uniqueEmployees = (clone $createdEpisodes)->distinct()->count('employee_id');

        $currentAssignments = EmployeeTaskAssignment::query()
            ->whereIn('employee_id', $employeeIds)
            ->whereNull('ended_at')
            ->whereIn('status', ['pending', 'acknowledged', 'in_progress'])
            ->whereHas('task', fn (Builder $query) => $query->whereNull('cancelled_at'));
        $currentOutstanding = (clone $currentAssignments)->count();
        $currentlyAcknowledged = (clone $currentAssignments)->where('status', 'acknowledged')->count();
        $currentlyInProgress = (clone $currentAssignments)->where('status', 'in_progress')->count();
        $currentOverdue = (clone $currentAssignments)
            ->whereHas('task', fn (Builder $query) => $query->whereNotNull('due_at')->where('due_at', '<', $period['now_utc']))
            ->count();

        $historyEventQuery = EmployeeTaskHistory::query()
            ->whereIn('action', ['assignment_created', 'assignment_ended'])
            ->where('created_at', '>=', $period['start_at_utc'])
            ->where('created_at', '<', $period['end_exclusive_at_utc'])
            ->whereHas('assignment', fn (Builder $query) => $query->whereIn('employee_id', $employeeIds));
        $historyEventCounts = $employeeIds === [] ? [] : (clone $historyEventQuery)
            ->selectRaw('action, COUNT(*) as aggregate')
            ->groupBy('action')
            ->pluck('aggregate', 'action')
            ->all();
        $historyEvents = $individual && $employeeIds !== []
            ? (clone $historyEventQuery)
                ->with(['assignment.employee:id,employee_id,first_name,middle_name,last_name', 'assignment.task:id,title'])
                ->orderBy('created_at')
                ->get(['id', 'employee_task_assignment_id', 'actor_name', 'action', 'created_at'])
            : collect();

        $createdTrend = $this->countDateTrend(
            (clone $episodeQuery)->where('assigned_at', '>=', $period['start_at_utc'])->where('assigned_at', '<', $period['end_exclusive_at_utc'])->get(['employee_task_id', 'employee_id', 'assigned_at']),
            'assigned_at',
            $period['dates']
        );
        $completedTrend = $this->countDateTrend(
            (clone $episodeQuery)->where('status', 'completed')->where('completed_at', '>=', $period['start_at_utc'])->where('completed_at', '<', $period['end_exclusive_at_utc'])->get(['completed_at']),
            'completed_at',
            $period['dates']
        );

        $employeeHistory = [];
        if ($individual && $employeeIds !== []) {
            $employeeHistory = (clone $episodeQuery)
                ->with(['task:id,title,priority,due_at', 'updates', 'histories'])
                ->where(function (Builder $query) use ($period) {
                    $query->where('assigned_at', '>=', $period['start_at_utc'])->where('assigned_at', '<', $period['end_exclusive_at_utc'])
                        ->orWhere(function (Builder $query) use ($period) {
                            $query->whereNotNull('completed_at')->where('completed_at', '>=', $period['start_at_utc'])->where('completed_at', '<', $period['end_exclusive_at_utc']);
                        })
                        ->orWhere(function (Builder $query) use ($period) {
                            $query->whereNotNull('ended_at')->where('ended_at', '>=', $period['start_at_utc'])->where('ended_at', '<', $period['end_exclusive_at_utc']);
                        })
                        ->orWhereNull('ended_at');
                })
                ->orderBy('assigned_at')
                ->get()
                ->map(fn (EmployeeTaskAssignment $assignment) => [
                    'assignment_id' => $assignment->id,
                    'task_id' => $assignment->employee_task_id,
                    'task_title' => $assignment->task?->title,
                    'priority' => $assignment->task?->priority,
                    'status' => $assignment->status,
                    'assigned_at' => $assignment->assigned_at,
                    'acknowledged_at' => $assignment->acknowledged_at,
                    'started_at' => $assignment->started_at,
                    'completed_at' => $assignment->completed_at,
                    'ended_at' => $assignment->ended_at,
                    'completion_notes' => $assignment->completion_notes,
                    'updates' => $assignment->updates->map(fn ($update) => [
                        'type' => $update->type,
                        'body' => $update->body,
                        'created_at' => $update->created_at,
                    ])->all(),
                    'history' => $assignment->histories->map(fn ($history) => [
                        'action' => $history->action,
                        'actor_name' => $history->actor_name,
                        'created_at' => $history->created_at,
                    ])->all(),
                ])->all();
        }

        return [
            'assignment_episodes_created' => $createdEpisodeCount,
            'unique_tasks_with_new_episodes' => $uniqueTasks,
            'unique_employees_assigned' => $uniqueEmployees,
            'completed_assignment_episodes' => $completedEpisodeCount,
            'cancelled_assignment_episodes' => $cancelledEpisodeCount,
            'currently_acknowledged_assignments' => $currentlyAcknowledged,
            'currently_in_progress_assignments' => $currentlyInProgress,
            'current_outstanding_assignments' => $currentOutstanding,
            'current_overdue_assignments' => $currentOverdue,
            'assignment_created_trend' => $createdTrend,
            'completion_trend' => $completedTrend,
            'assignment_history_event_counts' => [
                'assignment_created' => $historyEventCounts['assignment_created'] ?? 0,
                'assignment_ended' => $historyEventCounts['assignment_ended'] ?? 0,
            ],
            'assignment_history_events' => $individual ? $historyEvents->map(fn (EmployeeTaskHistory $event) => [
                'action' => $event->action,
                'occurred_at' => $event->created_at,
                'actor_name' => $event->actor_name,
                'task_title' => $event->assignment?->task?->title,
                'employee_id' => $event->assignment?->employee?->id,
                'employee_identifier' => $event->assignment?->employee?->employee_id,
            ])->all() : [],
            'employee_history' => $employeeHistory,
        ];
    }

    /**
     * @param iterable<object> $rows
     * @param list<string> $dates
     * @return list<array{date: string, count: int}>
     */
    private function countDateTrend(iterable $rows, string $timestampColumn, array $dates): array
    {
        $counts = [];
        foreach ($rows as $row) {
            $occurredAt = $row->{$timestampColumn};
            $date = CarbonImmutable::parse($occurredAt, $this->timezone())->setTimezone($this->timezone())->toDateString();
            $counts[$date] = ($counts[$date] ?? 0) + 1;
        }

        return array_map(fn (string $date) => ['date' => $date, 'count' => $counts[$date] ?? 0], $dates);
    }

    private function comparisonMetrics(array $reporting, array $attendance, array $performance, array $tasks, array $scope, array $previousPeriod): array
    {
        $employees = $this->employeesForScope($scope);
        $employeeIds = $employees->pluck('id')->all();
        $userIds = $employees->pluck('user_id')->filter()->unique()->values()->all();
        $reports = $employeeIds === [] ? collect() : DailyReport::query()->whereIn('employee_id', $employeeIds)
            ->whereBetween('report_date', [$previousPeriod['start_date'], $previousPeriod['end_date']])
            ->get(['id', 'employee_id', 'report_date', 'status', 'submitted_late', 'submitted_at'])
            ->keyBy(fn (DailyReport $report) => $this->employeeDateKey($report->employee_id, $report->report_date->toDateString()));
        $exceptions = $employeeIds === [] ? collect() : DailyReportException::query()->whereIn('employee_id', $employeeIds)
            ->whereBetween('exception_date', [$previousPeriod['start_date'], $previousPeriod['end_date']])
            ->get(['employee_id', 'exception_date'])
            ->mapWithKeys(fn (DailyReportException $exception) => [$this->employeeDateKey($exception->employee_id, $exception->exception_date->toDateString()) => true]);
        $attendanceRows = $userIds === [] ? collect() : AttendanceRecord::query()->whereIn('user_id', $userIds)
            ->whereBetween('attendance_date', [$previousPeriod['start_date'], $previousPeriod['end_date']])
            ->get(['user_id', 'attendance_date', 'check_in_at', 'status'])
            ->keyBy(fn (AttendanceRecord $record) => $this->employeeDateKey($record->user_id, $record->attendance_date->toDateString()));
        $previousReporting = $this->reportingMetrics($employees, $previousPeriod['dates'], $reports, $exceptions);
        $previousAttendance = $this->attendanceMetrics($employees, $previousPeriod['dates'], $attendanceRows, $exceptions);
        $previousPerformance = $this->performanceMetrics($employeeIds, $previousPeriod);
        $previousTasks = $this->taskMetrics($employeeIds, $previousPeriod, false);

        $metrics = [
            'reports_submitted' => [$reporting['reports_submitted'], $previousReporting['reports_submitted']],
            'compliance_percentage' => [$reporting['compliance_percentage'], $previousReporting['compliance_percentage']],
            'late_submissions' => [$reporting['late_submissions'], $previousReporting['late_submissions']],
            'recorded_attendance_days' => [$attendance['recorded_attendance_days'], $previousAttendance['recorded_attendance_days']],
            'punctuality_percentage' => [$attendance['punctuality_percentage'], $previousAttendance['punctuality_percentage']],
            'completed_assignment_episodes' => [$tasks['completed_assignment_episodes'], $previousTasks['completed_assignment_episodes']],
            'evaluation_count' => [$performance['evaluation_count'], $previousPerformance['evaluation_count']],
        ];
        $result = [];
        foreach ($metrics as $name => [$current, $previous]) {
            $result[$name] = ['current' => $current, 'previous' => $previous, 'change' => round($current - $previous, 2)];
        }

        return [
            'period' => collect($previousPeriod)->except(['dates', 'start_at_utc', 'end_exclusive_at_utc', 'now_utc'])->all(),
            'metrics' => $result,
        ];
    }

    /** @return array<string, mixed> */
    private function makePeriod(string $type, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $start = $start->startOfDay();
        $end = $end->startOfDay();
        $endExclusive = $end->addDay();
        $dates = [];
        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return [
            'type' => $type,
            'timezone' => $this->timezone(),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'start_at' => $start->toIso8601String(),
            'end_exclusive_at' => $endExclusive->toIso8601String(),
            'start_at_utc' => $start->setTimezone('UTC')->format('Y-m-d H:i:s'),
            'end_exclusive_at_utc' => $endExclusive->setTimezone('UTC')->format('Y-m-d H:i:s'),
            'now_utc' => CarbonImmutable::now($this->timezone())->setTimezone('UTC')->format('Y-m-d H:i:s'),
            'dates' => $dates,
        ];
    }

    /** @param array<string, mixed> $period
     *  @return array<string, mixed>
     */
    private function previousPeriod(array $period): array
    {
        $start = CarbonImmutable::parse($period['start_date'], $this->timezone());
        if ($period['type'] === 'weekly') {
            $previousStart = $start->subWeek();

            return $this->makePeriod('weekly', $previousStart, $previousStart->addDays(6));
        }

        $previousStart = $start->subMonth()->startOfMonth();

        return $this->makePeriod('monthly', $previousStart, $previousStart->endOfMonth());
    }

    private function parseDate(DateTimeInterface|string|null $date): CarbonImmutable
    {
        if ($date instanceof DateTimeInterface) {
            return CarbonImmutable::instance($date)->setTimezone($this->timezone());
        }

        return CarbonImmutable::parse($date ?? 'now', $this->timezone());
    }

    private function timezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }

    private function employeeDateKey(int|string $employeeId, string $date): string
    {
        return $employeeId.'|'.$date;
    }

    private function employeeSummary(Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'employee_id' => $employee->employee_id,
            'name' => $employee->full_name,
            'company' => $employee->company,
            'department_id' => $employee->department_id,
        ];
    }
}
