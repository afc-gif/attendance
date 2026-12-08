<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeTaskAssignment extends Model
{
    public const STATUSES = ['pending', 'acknowledged', 'in_progress', 'completed', 'cancelled'];

    protected $fillable = [
        'employee_task_id', 'employee_id', 'assigned_by', 'assigned_at', 'status',
        'acknowledged_at', 'started_at', 'completed_at', 'completion_notes', 'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime', 'acknowledged_at' => 'datetime',
            'started_at' => 'datetime', 'completed_at' => 'datetime', 'ended_at' => 'datetime',
        ];
    }

    public function task() { return $this->belongsTo(EmployeeTask::class, 'employee_task_id'); }
    public function employee() { return $this->belongsTo(Employee::class); }
    public function assignedBy() { return $this->belongsTo(User::class, 'assigned_by'); }
    public function updates() { return $this->hasMany(EmployeeTaskUpdate::class)->orderBy('created_at'); }
    public function histories() { return $this->hasMany(EmployeeTaskHistory::class)->orderBy('created_at'); }

    public function isOverdue(?\DateTimeInterface $at = null): bool
    {
        if (! $this->task?->due_at || in_array($this->status, ['completed', 'cancelled'], true) || $this->ended_at) {
            return false;
        }

        return $this->task->due_at->lt($at ? \Illuminate\Support\Carbon::instance($at) : now());
    }
}
