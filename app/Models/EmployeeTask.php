<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeTask extends Model
{
    use SoftDeletes;

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    protected $fillable = ['title', 'description', 'priority', 'due_at', 'created_by', 'cancelled_by', 'cancelled_at'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function cancelledBy() { return $this->belongsTo(User::class, 'cancelled_by'); }
    public function assignments() { return $this->hasMany(EmployeeTaskAssignment::class); }
    public function assignmentEpisodes() { return $this->assignments(); }
    public function activeAssignments() { return $this->assignments()->whereNull('ended_at'); }
    public function currentEmployees() { return $this->belongsToMany(Employee::class, 'employee_task_assignments')->wherePivotNull('ended_at')->distinct(); }
    public function historicalEmployees() { return $this->belongsToMany(Employee::class, 'employee_task_assignments')->distinct(); }
    public function histories() { return $this->hasMany(EmployeeTaskHistory::class)->orderBy('created_at'); }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }
}
