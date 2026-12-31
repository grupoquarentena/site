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
        DB::statement('ALTER TABLE eventos_outbox DROP CONSTRAINT IF EXISTS outbox_intencoes_check');
        DB::statement("ALTER TABLE eventos_outbox ADD CONSTRAINT outbox_intencoes_check CHECK (
            jsonb_typeof(intencoes) = 'array'
            AND jsonb_array_length(intencoes) = 2
            AND intencoes->0->>'papel' = 'CG'
            AND intencoes->1->>'papel' = 'SG'
            AND COALESCE(intencoes->0->>'chave', '') <> ''
            AND COALESCE(intencoes->1->>'chave', '') <> ''
            AND intencoes->0->>'chave' <> intencoes->1->>'chave'
        )");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE eventos_outbox DROP CONSTRAINT IF EXISTS outbox_intencoes_check');
        DB::statement("ALTER TABLE eventos_outbox ADD CONSTRAINT outbox_intencoes_check CHECK (jsonb_typeof(intencoes) = 'array' AND jsonb_array_length(intencoes) = 2)");
    }
};
