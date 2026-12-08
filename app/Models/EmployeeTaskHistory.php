<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeTaskHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'employee_task_id', 'employee_task_assignment_id', 'actor_user_id', 'actor_name',
        'action', 'old_values', 'new_values', 'created_at',
    ];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'created_at' => 'datetime'];
    }

    public function task() { return $this->belongsTo(EmployeeTask::class, 'employee_task_id'); }
    public function assignment() { return $this->belongsTo(EmployeeTaskAssignment::class, 'employee_task_assignment_id'); }
    public function actor() { return $this->belongsTo(User::class, 'actor_user_id'); }
}
