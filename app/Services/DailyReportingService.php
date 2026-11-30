<?php

namespace App\Services;

use App\Models\AttendanceSetting;
use App\Models\DailyReport;
use App\Models\HrSetting;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use UnexpectedValueException;

class DailyReportingService
{
    public const SETTING_KEY = 'daily_report_submission_deadline';

    private ?string $cachedDeadline = null;

    private ?array $cachedWorkingDays = null;

    public function deadline(): string
    {
        if ($this->cachedDeadline !== null) {
            return $this->cachedDeadline;
        }

        $deadline = (string) HrSetting::getValue(
            self::SETTING_KEY,
            config('attendance.daily_reporting_default_deadline')
        );

        if (! preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $deadline)) {
            throw new UnexpectedValueException('The saved daily reporting deadline is invalid.');
        }

        return $this->cachedDeadline = $deadline;
    }

    public function formattedDeadline(): string
    {
        return $this->deadlineAt(CarbonImmutable::now($this->timezone())->toDateString())->format('g:i A');
    }

    public function isLate(string $reportDate, DateTimeInterface|string $submittedAt): bool
    {
        $submittedAt = CarbonImmutable::parse($submittedAt, $this->timezone())
            ->setTimezone($this->timezone());

        return $submittedAt->greaterThan($this->deadlineAt($reportDate));
    }

    public function isOverdue(string $reportDate, DateTimeInterface|string|null $checkedAt = null): bool
    {
        if (! $this->isWorkingDay($reportDate)) {
            return false;
        }

        $checkedAt = CarbonImmutable::parse($checkedAt ?? CarbonImmutable::now($this->timezone()), $this->timezone())
            ->setTimezone($this->timezone());

        return $checkedAt->greaterThan($this->deadlineAt($reportDate));
    }

    public function isWorkingDay(string $reportDate): bool
    {
        $workingDays = $this->cachedWorkingDays ??= AttendanceSetting::workingDays();
        $day = CarbonImmutable::parse($reportDate, $this->timezone())->format('l');

        return in_array($day, $workingDays, true);
    }

    public function isReportLate(DailyReport $report): bool
    {
        return (bool) $report->submitted_late;
    }

    private function deadlineAt(string $reportDate): CarbonImmutable
    {
        $timezone = $this->timezone();
        $date = CarbonImmutable::parse($reportDate, $timezone)->toDateString();

        return CarbonImmutable::parse($date.' '.$this->deadline(), $timezone);
    }

    private function timezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }
}
