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
        DB::statement(<<<'SQL'
CREATE OR REPLACE FUNCTION escalas_reuniao_integridade() RETURNS trigger AS $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM usuarios u WHERE u.id = NEW.usuario_id AND u.pessoa_id = NEW.pessoa_id) THEN
        RAISE EXCEPTION 'escalas_reuniao: usuario_id não pertence à pessoa';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM designacoes_servico d WHERE d.id = NEW.designacao_servico_id AND d.pessoa_id = NEW.pessoa_id) THEN
        RAISE EXCEPTION 'escalas_reuniao: designacao_servico_id não pertence à pessoa';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
        DB::statement('CREATE TRIGGER escalas_reuniao_integridade_trigger BEFORE INSERT OR UPDATE ON escalas_reuniao FOR EACH ROW EXECUTE FUNCTION escalas_reuniao_integridade()');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('DROP TRIGGER IF EXISTS escalas_reuniao_integridade_trigger ON escalas_reuniao');
        DB::statement('DROP FUNCTION IF EXISTS escalas_reuniao_integridade()');
    }
};
