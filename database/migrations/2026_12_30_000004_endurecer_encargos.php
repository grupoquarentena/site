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
        DB::statement("UPDATE encargos SET responsabilidades = '[\"Pendente de detalhamento editorial\"]'::jsonb WHERE responsabilidades IS NULL");
        DB::statement('UPDATE encargos SET duracao_quantidade = 1 WHERE duracao_quantidade IS NULL');
        DB::statement("UPDATE encargos SET duracao_unidade = 'ano' WHERE duracao_unidade IS NULL");
        DB::statement("UPDATE encargos SET decisao_ref = 'catalogo-inicial' WHERE decisao_ref IS NULL");
        DB::statement('UPDATE encargos SET revisao = 1 WHERE revisao IS NULL');
        DB::statement('ALTER TABLE encargos ALTER COLUMN responsabilidades SET NOT NULL');
        DB::statement('ALTER TABLE encargos ALTER COLUMN duracao_quantidade SET NOT NULL');
        DB::statement('ALTER TABLE encargos ALTER COLUMN duracao_unidade SET NOT NULL');
        DB::statement('ALTER TABLE encargos ALTER COLUMN decisao_ref SET NOT NULL');
        DB::statement('ALTER TABLE encargos ALTER COLUMN revisao SET NOT NULL');
        DB::statement('ALTER TABLE encargos ADD CONSTRAINT encargos_duracao_limite_check CHECK (duracao_quantidade BETWEEN 1 AND 60)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('ALTER TABLE encargos DROP CONSTRAINT IF EXISTS encargos_duracao_limite_check');
    }
};
