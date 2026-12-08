<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->string('priority')->default('normal');
            $table->timestampTz('due_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['priority', 'due_at']);
            $table->index(['created_by', 'created_at']);
        });

        Schema::create('employee_task_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_task_id')->constrained('employee_tasks')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at');
            $table->string('status')->default('pending');
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->text('completion_notes')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->index(['employee_id', 'status', 'assigned_at']);
            $table->index(['employee_task_id', 'status']);
        });

        // PostgreSQL and SQLite both support partial unique indexes. Historical rows
        // remain, while only one open assignment for a task/employee pair is allowed.
        DB::statement('CREATE UNIQUE INDEX employee_task_one_open_assignment ON employee_task_assignments (employee_task_id, employee_id) WHERE ended_at IS NULL');

        Schema::create('employee_task_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_task_assignment_id')->constrained('employee_task_assignments')->restrictOnDelete();
            $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->text('body');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['employee_task_assignment_id', 'created_at']);
            $table->index(['type', 'created_at']);
        });

        Schema::create('employee_task_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_task_id')->constrained('employee_tasks')->restrictOnDelete();
            $table->foreignId('employee_task_assignment_id')->nullable()->constrained('employee_task_assignments')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('action');
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['employee_task_id', 'created_at']);
            $table->index(['employee_task_assignment_id', 'created_at'], 'employee_task_history_assignment_idx');
            $table->index(['actor_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_task_histories');
        Schema::dropIfExists('employee_task_updates');
        DB::statement('DROP INDEX IF EXISTS employee_task_one_open_assignment');
        Schema::dropIfExists('employee_task_assignments');
        Schema::dropIfExists('employee_tasks');
    }
};
