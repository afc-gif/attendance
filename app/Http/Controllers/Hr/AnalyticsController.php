<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\HrDepartment;
use App\Models\User;
use App\Services\HrAnalyticsService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AnalyticsController extends Controller
{
    public function index(Request $request, HrAnalyticsService $analytics)
    {
        $filters = $this->validatedFilters($request);

        if (! empty($filters['employee_id'])) {
            $query = array_filter([
                'company' => $filters['company'] ?? null,
                'department_id' => $filters['department_id'] ?? null,
                'period' => $filters['period'],
                'date' => $filters['date'] ?? null,
            ], fn ($value) => $value !== null && $value !== '');

            return redirect()->route('admin.hr.analytics.employee', [
                'employee' => $filters['employee_id'],
                ...$query,
            ]);
        }

        $actor = $request->user();
        $company = $filters['company'] ?? null;
        $date = $filters['date'] ?? now(config('app.timezone'))->toDateString();
        $periodType = $filters['period'];
        $data = null;

        // HR must choose a company. Super Admin may request the combined scope.
        if ($company !== null || $actor->isSuperAdmin()) {
            $data = $this->generate($analytics, $actor, $filters, $company, $date, null);
        }

        return $this->renderDashboard($data, $company, $filters, $date, $periodType);
    }

    public function employee(Request $request, Employee $employee, HrAnalyticsService $analytics)
    {
        $context = $this->individualContext($request, $employee, $analytics);

        return $this->renderDashboard(
            $context['data'],
            $context['company'],
            $context['filters'],
            $context['date'],
            $context['filters']['period'],
            $employee
        );
    }

    public function export(Request $request, HrAnalyticsService $analytics): \Symfony\Component\HttpFoundation\Response
    {
        $filters = $this->validatedFilters($request);
        if (! empty($filters['employee_id'])) {
            $query = array_filter([
                'company' => $filters['company'] ?? null,
                'department_id' => $filters['department_id'] ?? null,
                'period' => $filters['period'],
                'date' => $filters['date'] ?? null,
            ], fn ($value) => $value !== null && $value !== '');

            return redirect()->route('admin.hr.analytics.employee.export', [
                'employee' => $filters['employee_id'],
                ...$query,
            ]);
        }

        $actor = $request->user();
        $company = $filters['company'] ?? null;
        $date = $filters['date'] ?? now(config('app.timezone'))->toDateString();
        $data = $this->generate($analytics, $actor, $filters, $company, $date, null);
        $insights = $this->managementInsights($data);
        $html = view('admin.hr.analytics.pdf.company', compact('data', 'insights'))->render();
        $scopeName = $data['scope']['company'] ?? 'artsci-afc';
        $filename = sprintf(
            'hr-analytics-%s-%s-%s-to-%s.pdf',
            Str::slug($scopeName),
            $data['period']['type'],
            $data['period']['start_date'],
            $data['period']['end_date']
        );

        return $this->pdfResponse($html, $filename);
    }

    public function exportEmployee(Request $request, Employee $employee, HrAnalyticsService $analytics): Response
    {
        $context = $this->individualContext($request, $employee, $analytics);
        $insights = $this->managementInsights($context['data']);
        $html = view('admin.hr.analytics.pdf.employee', [
            'data' => $context['data'],
            'insights' => $insights,
            'employee' => $employee,
        ])->render();
        $filename = sprintf(
            'hr-analytics-%s-%s-%s-%s-to-%s.pdf',
            Str::slug($context['company']),
            Str::slug($employee->employee_id),
            $context['data']['period']['type'],
            $context['data']['period']['start_date'],
            $context['data']['period']['end_date']
        );

        return $this->pdfResponse($html, $filename);
    }

    /** @return array<string, mixed> */
    private function validatedFilters(Request $request): array
    {
        $filters = $request->validate([
            'company' => ['nullable', Rule::in(HrAnalyticsService::COMPANIES)],
            'department_id' => ['nullable', 'integer', 'exists:hr_departments,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'period' => ['nullable', Rule::in(['weekly', 'monthly'])],
            'date' => ['nullable', 'date'],
        ]);
        $filters['period'] = $filters['period'] ?? 'weekly';

        if (($filters['department_id'] ?? null) !== null || ($filters['employee_id'] ?? null) !== null) {
            if (empty($filters['company'])) {
                throw ValidationException::withMessages(['company' => 'Select ARTSCI or AFC before filtering by department or employee.']);
            }
        }

        if (! empty($filters['department_id'])) {
            $department = HrDepartment::query()->findOrFail($filters['department_id']);
            abort_if($department->company !== $filters['company'], 404);
        }
        if (! empty($filters['employee_id'])) {
            $employee = Employee::query()->findOrFail($filters['employee_id']);
            abort_if($employee->company !== $filters['company'], 404);
            if (! empty($filters['department_id'])) {
                abort_if($employee->department_id !== (int) $filters['department_id'], 404);
            }
        }

        return $filters;
    }

    /** @param array<string, mixed> $filters
     *  @return array<string, mixed>
     */
    private function generate(
        HrAnalyticsService $analytics,
        User $actor,
        array $filters,
        ?string $company,
        string $date,
        ?int $employeeId
    ): array {
        $method = $filters['period'] === 'monthly' ? 'monthly' : 'weekly';

        return $analytics->{$method}(
            $actor,
            $company,
            isset($filters['department_id']) ? (int) $filters['department_id'] : null,
            $employeeId,
            $date
        );
    }

    /**
     * @return array{filters: array<string, mixed>, actor: User, company: string, date: string, data: array<string, mixed>}
     */
    private function individualContext(Request $request, Employee $employee, HrAnalyticsService $analytics): array
    {
        $filters = $this->validatedFilters($request);
        /** @var User $actor */
        $actor = $request->user();

        // Individual reports always use the employee's single company, even for Super Admin.
        $company = $filters['company'] ?? ($actor->isSuperAdmin() ? $employee->company : null);
        if ($company === null) {
            throw ValidationException::withMessages(['company' => 'Select ARTSCI or AFC to view individual analytics.']);
        }
        abort_if($employee->company !== $company, 404);

        if (isset($filters['department_id'])) {
            $department = HrDepartment::query()->findOrFail($filters['department_id']);
            abort_if($department->company !== $company || $employee->department_id !== $department->id, 404);
        }

        $date = $filters['date'] ?? now(config('app.timezone'))->toDateString();
        $data = $this->generate($analytics, $actor, $filters, $company, $date, $employee->id);
        $filters['employee_id'] = $employee->id;

        return compact('filters', 'actor', 'company', 'date', 'data');
    }

    private function pdfResponse(string $html, string $filename): Response
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->setPaper('a4', 'portrait');
        $pdf->loadHtml($html);
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @param array<string, mixed>|null $data
     *  @param array<string, mixed> $filters
     */
    private function renderDashboard(
        ?array $data,
        ?string $company,
        array $filters,
        string $date,
        string $periodType,
        ?Employee $employee = null
    ) {
        $departments = $company === null
            ? collect()
            : HrDepartment::query()->where('company', $company)->orderBy('name')->get(['id', 'name']);
        $employeeOptions = $company === null
            ? collect()
            : Employee::query()
                ->where('company', $company)
                ->when(! empty($filters['department_id']), fn ($query) => $query->where('department_id', $filters['department_id']))
                ->orderBy('first_name')->orderBy('last_name')
                ->get(['id', 'employee_id', 'first_name', 'middle_name', 'last_name', 'department_id']);
        $insights = $data ? $this->managementInsights($data) : ['observations' => [], 'recommendations' => []];

        return view('admin.hr.analytics.index', compact(
            'data', 'company', 'filters', 'date', 'periodType', 'departments', 'employeeOptions', 'employee', 'insights'
        ));
    }

    /** @param array<string, mixed> $data
     *  @return array{observations: list<string>, recommendations: list<string>}
     */
    private function managementInsights(array $data): array
    {
        $observations = [];
        $recommendations = [];
        $reporting = $data['daily_reporting'];
        $attendance = $data['attendance'];
        $performance = $data['performance'];
        $tasks = $data['tasks'];

        $observations[] = $reporting['eligible_employee_days'] > 0
            ? sprintf(
                'Daily reporting compliance was %s%% (%d of %d eligible employee-days), with %d late submissions.',
                number_format($reporting['compliance_percentage'], 2),
                $reporting['reports_submitted'],
                $reporting['eligible_employee_days'],
                $reporting['late_submissions']
            )
            : 'No eligible employee-days were available, so a daily reporting compliance rate cannot be calculated.';
        $punctualityDenominator = $attendance['present_days'] + $attendance['late_days'];
        $observations[] = $attendance['scheduled_attendance_days'] > 0
            ? sprintf(
                'Attendance coverage was %s%%; %s, with %d explicitly absent records.',
                number_format($attendance['coverage_percentage'], 2),
                $punctualityDenominator > 0
                    ? 'punctuality was '.number_format($attendance['punctuality_percentage'], 2).'% across present and late records'
                    : 'no present or late records were available to calculate punctuality',
                $attendance['confirmed_absence_days']
            )
            : 'No scheduled attendance days were available; attendance coverage and punctuality rates cannot be calculated.';
        $observations[] = sprintf(
            '%d assignment episodes were created, %d were completed, %d were cancelled, and %d current assignments are overdue.',
            $tasks['assignment_episodes_created'],
            $tasks['completed_assignment_episodes'],
            $tasks['cancelled_assignment_episodes'],
            $tasks['current_overdue_assignments']
        );
        $observations[] = $performance['evaluation_count'] > 0
            ? sprintf('%d categorical performance evaluations were recorded; category distributions are shown without deriving a score.', $performance['evaluation_count'])
            : 'No performance evaluations were recorded in this period, so no evaluation trend can be concluded.';

        foreach ([
            'reports_submitted' => 'reports submitted',
            'late_submissions' => 'late submissions',
            'recorded_attendance_days' => 'recorded attendance days',
            'completed_assignment_episodes' => 'completed assignment episodes',
            'evaluation_count' => 'performance evaluations',
        ] as $metric => $label) {
            $comparison = $data['comparison']['metrics'][$metric] ?? null;
            if ($comparison !== null && $comparison['change'] != 0) {
                $direction = $comparison['change'] > 0 ? 'increased' : 'decreased';
                $observations[] = sprintf(
                    '%s %s by %s compared with the previous period.',
                    ucfirst($label),
                    $direction,
                    number_format(abs($comparison['change']), 2)
                );
            }
        }

        if ($reporting['reports_not_submitted'] > 0) {
            $recommendations[] = sprintf('Review the %d eligible employee-days without a submitted report and determine whether follow-up or an HR exception is appropriate.', $reporting['reports_not_submitted']);
        }
        if ($reporting['late_submissions'] > 0) {
            $recommendations[] = sprintf('Review the %d late submissions with their teams to identify whether the reporting deadline or submission process needs attention.', $reporting['late_submissions']);
        }
        if ($attendance['missing_attendance_records'] > 0) {
            $recommendations[] = sprintf('Reconcile %d missing attendance records on scheduled days before drawing attendance conclusions.', $attendance['missing_attendance_records']);
        }
        if ($attendance['confirmed_absence_days'] > 0) {
            $recommendations[] = sprintf('Review the %d records explicitly marked absent against approved leave and attendance records.', $attendance['confirmed_absence_days']);
        }
        if ($tasks['current_overdue_assignments'] > 0) {
            $recommendations[] = sprintf('Check in on %d current overdue assignments and record any blockers or revised plans through task management.', $tasks['current_overdue_assignments']);
        }
        if ($recommendations === []) {
            $recommendations[] = 'No follow-up recommendation is triggered by the available period metrics.';
        }

        return compact('observations', 'recommendations');
    }
}
