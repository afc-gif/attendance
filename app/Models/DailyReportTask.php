<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyReportTask extends Model
{
    protected $fillable = ['daily_report_id', 'task_description', 'status', 'progress_details'];

    public function report()
    {
        return $this->belongsTo(DailyReport::class, 'daily_report_id');
    }
}
