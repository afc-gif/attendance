<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeTaskUpdate extends Model
{
    public $timestamps = false;

    protected $fillable = ['employee_task_assignment_id', 'author_user_id', 'type', 'body', 'created_at'];

    protected function casts(): array { return ['created_at' => 'datetime']; }

    public function assignment() { return $this->belongsTo(EmployeeTaskAssignment::class, 'employee_task_assignment_id'); }
    public function author() { return $this->belongsTo(User::class, 'author_user_id'); }
}
