<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Active-only HR organization uniqueness requires PostgreSQL or SQLite partial indexes.');
        }

        DB::statement('DROP INDEX IF EXISTS hr_departments_company_name_unique');
        DB::statement('DROP INDEX IF EXISTS hr_positions_company_title_unique');

        DB::statement(
            'CREATE UNIQUE INDEX hr_departments_company_name_active_unique '
            .'ON hr_departments (company, name) WHERE deleted_at IS NULL'
        );
        DB::statement(
            'CREATE UNIQUE INDEX hr_positions_company_title_active_unique '
            .'ON hr_positions (company, title) WHERE deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS hr_departments_company_name_active_unique');
        DB::statement('DROP INDEX IF EXISTS hr_positions_company_title_active_unique');

        DB::statement(
            'CREATE UNIQUE INDEX hr_departments_company_name_unique '
            .'ON hr_departments (company, name)'
        );
        DB::statement(
            'CREATE UNIQUE INDEX hr_positions_company_title_unique '
            .'ON hr_positions (company, title)'
        );
    }
};
