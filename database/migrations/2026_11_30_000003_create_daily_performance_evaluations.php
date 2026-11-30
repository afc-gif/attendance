<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_performance_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('evaluating_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('evaluation_date');
            $table->foreignId('daily_report_id')->nullable()->constrained('daily_reports')->nullOnDelete();
            $table->string('dressing_appearance')->nullable();
            $table->string('professional_conduct')->nullable();
            $table->string('teamwork')->nullable();
            $table->string('communication')->nullable();
            $table->string('productivity')->nullable();
            $table->string('initiative')->nullable();
            $table->string('quality_of_work')->nullable();
            $table->string('punctuality')->nullable();
            $table->text('comments')->nullable();
            $table->timestamp('evaluated_at');
            $table->timestamps();
            $table->index(['employee_id', 'evaluation_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_performance_evaluations');
    }
};
