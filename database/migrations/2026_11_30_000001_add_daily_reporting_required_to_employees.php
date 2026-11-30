<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('daily_reporting_required')->default(false)->after('employment_status');
            $table->index('daily_reporting_required');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropIndex(['daily_reporting_required']);
            $table->dropColumn('daily_reporting_required');
        });
    }
};
