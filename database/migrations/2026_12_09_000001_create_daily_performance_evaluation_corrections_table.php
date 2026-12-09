<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_performance_evaluation_corrections', function (Blueprint $table) {
            $table->id();
            // Keep identifiers as durable audit values even if the associated records are later removed.
            $table->unsignedBigInteger('evaluation_id');
            $table->unsignedBigInteger('employee_id');
            $table->json('original_values');
            $table->json('updated_values');
            $table->text('reason');
            $table->unsignedBigInteger('correcting_user_id');
            $table->string('correcting_user_name');
            $table->timestamp('corrected_at');
            $table->timestamps();
            $table->index(['evaluation_id', 'corrected_at']);
            $table->index(['employee_id', 'corrected_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_performance_evaluation_corrections');
    }
};
