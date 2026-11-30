<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('report_date');
            $table->text('work_completed')->nullable();
            $table->text('progress')->nullable();
            $table->text('outstanding_work')->nullable();
            $table->text('challenges')->nullable();
            $table->text('support_required')->nullable();
            $table->text('next_day_plans')->nullable();
            $table->text('additional_notes')->nullable();
            $table->string('status')->default('submitted');
            $table->boolean('submitted_late')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'report_date']);
            $table->index(['report_date', 'status']);
        });

        Schema::create('daily_report_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_report_id')->constrained('daily_reports')->cascadeOnDelete();
            $table->text('task_description');
            $table->string('status');
            $table->text('progress_details')->nullable();
            $table->timestamps();
            $table->index(['daily_report_id', 'status']);
        });

        Schema::create('daily_report_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_report_id')->constrained('daily_reports')->cascadeOnDelete();
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision');
            $table->text('comments')->nullable();
            $table->timestamp('reviewed_at');
            $table->timestamps();
            $table->index(['daily_report_id', 'reviewed_at']);
        });

        Schema::create('daily_report_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('exception_date');
            $table->string('exception_type');
            $table->text('reason');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'exception_date']);
            $table->index(['exception_date', 'exception_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_report_exceptions');
        Schema::dropIfExists('daily_report_reviews');
        Schema::dropIfExists('daily_report_tasks');
        Schema::dropIfExists('daily_reports');
    }
};
