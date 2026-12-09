<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyPerformanceEvaluationCorrection extends Model
{
    protected $fillable = [
        'evaluation_id',
        'employee_id',
        'original_values',
        'updated_values',
        'reason',
        'correcting_user_id',
        'correcting_user_name',
        'corrected_at',
    ];

    protected function casts(): array
    {
        return [
            'original_values' => 'array',
            'updated_values' => 'array',
            'corrected_at' => 'datetime',
        ];
    }

    public function evaluation()
    {
        return $this->belongsTo(DailyPerformanceEvaluation::class, 'evaluation_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function correctingUser()
    {
        return $this->belongsTo(User::class, 'correcting_user_id');
    }
}
