<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Postgres has no equality operator for the plain `json` type, so
     * `SELECT DISTINCT sections.*` fails with "could not identify an equality
     * operator for type json". Filament's Select / SelectFilter on BelongsToMany
     * `sections` relations (Users, Assignments, Learning Materials) issues
     * `SELECT DISTINCT sections.*`, 500'ing those admin pages on Postgres.
     */
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE sections
            ALTER COLUMN ffg_settings TYPE jsonb
            USING ffg_settings::jsonb
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE sections
            ALTER COLUMN ffg_settings TYPE json
            USING ffg_settings::json
        SQL);
    }
};
