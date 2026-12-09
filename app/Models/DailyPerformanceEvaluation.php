<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyPerformanceEvaluation extends Model
{
    protected $fillable = [
        'employee_id', 'evaluating_user_id', 'evaluation_date', 'daily_report_id',
        'dressing_appearance', 'professional_conduct', 'teamwork', 'communication',
        'productivity', 'initiative', 'quality_of_work', 'punctuality', 'comments', 'evaluated_at',
    ];

    protected function casts(): array
    {
        return ['evaluation_date' => 'date', 'evaluated_at' => 'datetime'];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function evaluator()
    {
        return $this->belongsTo(User::class, 'evaluating_user_id');
    }

    public function report()
    {
        return $this->belongsTo(DailyReport::class, 'daily_report_id');
    }

    public function corrections()
    {
        return $this->hasMany(DailyPerformanceEvaluationCorrection::class, 'evaluation_id')->orderBy('corrected_at');
    }
}
