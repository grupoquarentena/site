<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE auditorias DROP CONSTRAINT IF EXISTS auditorias_ator_tipo_check');
            DB::statement("ALTER TABLE auditorias ADD CONSTRAINT auditorias_ator_tipo_check CHECK (ator_tipo IN ('usuario', 'integracao', 'job', 'sistema', 'publico'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE auditorias DROP CONSTRAINT IF EXISTS auditorias_ator_tipo_check');
            DB::statement("ALTER TABLE auditorias ADD CONSTRAINT auditorias_ator_tipo_check CHECK (ator_tipo IN ('usuario', 'integracao', 'job', 'sistema'))");
        }
    }
};
