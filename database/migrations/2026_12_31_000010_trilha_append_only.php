<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        // Trilha append-only: bloqueia UPDATE/DELETE/TRUNCATE pelo contexto da aplicação (inclusive SQL direto).
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION auditorias_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'auditorias é append-only: % não é permitido', TG_OP;
END;
$$ LANGUAGE plpgsql;
SQL);
        DB::unprepared('DROP TRIGGER IF EXISTS auditorias_sem_update_delete ON auditorias');
        DB::unprepared('CREATE TRIGGER auditorias_sem_update_delete BEFORE UPDATE OR DELETE ON auditorias FOR EACH ROW EXECUTE FUNCTION auditorias_append_only()');
        DB::unprepared('DROP TRIGGER IF EXISTS auditorias_sem_truncate ON auditorias');
        DB::unprepared('CREATE TRIGGER auditorias_sem_truncate BEFORE TRUNCATE ON auditorias FOR EACH STATEMENT EXECUTE FUNCTION auditorias_append_only()');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared('DROP TRIGGER IF EXISTS auditorias_sem_update_delete ON auditorias');
        DB::unprepared('DROP TRIGGER IF EXISTS auditorias_sem_truncate ON auditorias');
        DB::unprepared('DROP FUNCTION IF EXISTS auditorias_append_only()');
    }
};
