<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyReportReview extends Model
{
    protected $fillable = ['daily_report_id', 'reviewer_user_id', 'decision', 'comments', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function report()
    {
        return $this->belongsTo(DailyReport::class, 'daily_report_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewer_user_id');
    }
}
