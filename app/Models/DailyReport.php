<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyReport extends Model
{
    protected $fillable = [
        'employee_id', 'user_id', 'report_date', 'work_completed', 'progress',
        'outstanding_work', 'challenges', 'support_required', 'next_day_plans',
        'additional_notes', 'status', 'submitted_late', 'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'submitted_late' => 'boolean',
            'submitted_at' => 'datetime',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tasks()
    {
        return $this->hasMany(DailyReportTask::class);
    }

    public function reviews()
    {
        return $this->hasMany(DailyReportReview::class)->latest('reviewed_at');
    }
}
