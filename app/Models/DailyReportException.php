<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyReportException extends Model
{
    protected $fillable = ['employee_id', 'exception_date', 'exception_type', 'reason', 'recorded_by'];

    protected function casts(): array
    {
        return ['exception_date' => 'date'];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function history()
    {
        return $this->hasMany(DailyReportExceptionHistory::class)->orderBy('recorded_at');
    }
}
