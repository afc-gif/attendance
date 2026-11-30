<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyReportExceptionHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'daily_report_exception_id',
        'employee_id',
        'exception_date',
        'previous_exception_type',
        'previous_reason',
        'new_exception_type',
        'new_reason',
        'actor_user_id',
        'actor_name',
        'action',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'exception_date' => 'date',
            'recorded_at' => 'datetime',
        ];
    }

    public function exception()
    {
        return $this->belongsTo(DailyReportException::class, 'daily_report_exception_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
