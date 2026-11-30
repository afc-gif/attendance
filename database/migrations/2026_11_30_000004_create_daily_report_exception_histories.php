<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_report_exception_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_report_exception_id')
                ->constrained('daily_report_exceptions')
                ->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('exception_date');
            $table->string('previous_exception_type')->nullable();
            $table->text('previous_reason')->nullable();
            $table->string('new_exception_type');
            $table->text('new_reason');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('action');
            $table->timestamp('recorded_at');
            $table->index(['employee_id', 'exception_date', 'recorded_at'], 'daily_report_exception_history_lookup');
        });

        DB::table('daily_report_exceptions as exceptions')
            ->leftJoin('users', 'users.id', '=', 'exceptions.recorded_by')
            ->select([
                'exceptions.id as exception_id',
                'exceptions.employee_id',
                'exceptions.exception_date',
                'exceptions.exception_type',
                'exceptions.reason',
                'exceptions.recorded_by',
                'exceptions.updated_at',
                'exceptions.created_at',
                'users.name as recorded_by_name',
            ])
            ->chunkById(500, function ($exceptions): void {
                $history = $exceptions->map(fn ($exception) => [
                    'daily_report_exception_id' => $exception->exception_id,
                    'employee_id' => $exception->employee_id,
                    'exception_date' => $exception->exception_date,
                    'previous_exception_type' => null,
                    'previous_reason' => null,
                    'new_exception_type' => $exception->exception_type,
                    'new_reason' => $exception->reason,
                    'actor_user_id' => $exception->recorded_by,
                    'actor_name' => $exception->recorded_by_name ?? 'Unknown / deleted user',
                    'action' => 'legacy_backfilled_created',
                    'recorded_at' => $exception->updated_at ?? $exception->created_at ?? now(),
                ])->all();

                DB::table('daily_report_exception_histories')->insert($history);
            }, 'exceptions.id', 'exception_id');
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_report_exception_histories');
    }
};
