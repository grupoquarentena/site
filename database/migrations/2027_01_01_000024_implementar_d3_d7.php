<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->boolean('pendente_ativacao')->default(false)->after('ativo');
        });

        Schema::table('password_reset_tokens', function (Blueprint $table): void {
            $table->unsignedSmallInteger('tentativas')->default(0)->after('created_at');
            $table->timestampTz('expira_em')->nullable()->after('tentativas');
            $table->timestampTz('usado_em')->nullable()->after('expira_em');
        });

        // D6: completa o catálogo de capacidades de gestão delegáveis; barreiras (kit/tesouraria/root) ficam fora.
        $catalogo = [
            ['chave' => 'gestao_configuracao', 'descricao' => 'Gestão de configuração institucional', 'dominio' => 'comunicacao'],
            ['chave' => 'gestao_agenda', 'descricao' => 'Gestão da agenda de reuniões', 'dominio' => 'reunioes'],
            ['chave' => 'gestao_escala', 'descricao' => 'Gestão da escala da dupla', 'dominio' => 'servico'],
            ['chave' => 'gestao_recepcao', 'descricao' => 'Gestão da recepção e privacidade', 'dominio' => 'comunicacao'],
            ['chave' => 'gestao_atendimento', 'descricao' => 'Gestão do atendimento e triagem', 'dominio' => 'comunicacao'],
        ];
        foreach ($catalogo as $item) {
            if (DB::table('permissoes')->where('chave', $item['chave'])->doesntExist()) {
                DB::table('permissoes')->insert($item + ['created_at' => now(), 'updated_at' => now()]);
            }
        }

        // D4: barreira de banco contra dois encargos da Mesa simultâneos para a mesma pessoa;
        // Mesa + moderação continua permitido (o filtro é apenas tipo = 'mesa').
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION quarentena_bloqueia_acumulo_mesa() RETURNS trigger LANGUAGE plpgsql AS $$
                DECLARE v_tipo varchar;
                BEGIN
                    IF NEW.status <> 'ativo' THEN
                        RETURN NEW;
                    END IF;
                    SELECT tipo INTO v_tipo FROM encargos WHERE id = NEW.encargo_id;
                    IF v_tipo IS DISTINCT FROM 'mesa' THEN
                        RETURN NEW;
                    END IF;
                    -- Serializa transações concorrentes da mesma pessoa (inclusive SQL direto).
                    PERFORM pg_advisory_xact_lock(hashtext('quarentena:mesa:' || NEW.pessoa_id::text)::bigint);
                    IF EXISTS (
                        SELECT 1 FROM designacoes_servico d
                        JOIN encargos e ON e.id = d.encargo_id
                        WHERE d.pessoa_id = NEW.pessoa_id
                          AND d.status = 'ativo'
                          AND e.tipo = 'mesa'
                          AND d.id <> COALESCE(NEW.id, -1)
                          AND d.inicio < NEW.termino
                          AND d.termino > NEW.inicio
                    ) THEN
                        RAISE EXCEPTION 'D4: pessoa não pode acumular dois encargos da Mesa no mesmo período' USING ERRCODE = '23514';
                    END IF;
                    RETURN NEW;
                END;
                $$;
                CREATE TRIGGER designacoes_sem_acumulo_mesa
                    BEFORE INSERT OR UPDATE ON designacoes_servico
                    FOR EACH ROW EXECUTE FUNCTION quarentena_bloqueia_acumulo_mesa();
                CREATE OR REPLACE FUNCTION quarentena_impede_mudanca_tipo_encargo() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF NEW.tipo IS DISTINCT FROM OLD.tipo THEN
                        RAISE EXCEPTION 'D4: tipo do encargo é imutável (moderação/mesa)' USING ERRCODE = '23514';
                    END IF;
                    RETURN NEW;
                END;
                $$;
                CREATE TRIGGER encargos_tipo_imutavel
                    BEFORE UPDATE OF tipo ON encargos
                    FOR EACH ROW EXECUTE FUNCTION quarentena_impede_mudanca_tipo_encargo();
                SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER designacoes_mesa_insert
                BEFORE INSERT ON designacoes_servico
                WHEN NEW.status = 'ativo'
                     AND (SELECT tipo FROM encargos WHERE id = NEW.encargo_id) = 'mesa'
                     AND EXISTS (
                         SELECT 1 FROM designacoes_servico d JOIN encargos e ON e.id = d.encargo_id
                         WHERE d.pessoa_id = NEW.pessoa_id AND d.status = 'ativo' AND e.tipo = 'mesa'
                           AND d.inicio < NEW.termino AND d.termino > NEW.inicio
                     )
                BEGIN
                    SELECT RAISE(ABORT, 'D4: pessoa não pode acumular dois encargos da Mesa no mesmo período');
                END;
                SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER designacoes_mesa_update
                BEFORE UPDATE ON designacoes_servico
                WHEN NEW.status = 'ativo'
                     AND (SELECT tipo FROM encargos WHERE id = NEW.encargo_id) = 'mesa'
                     AND EXISTS (
                         SELECT 1 FROM designacoes_servico d JOIN encargos e ON e.id = d.encargo_id
                         WHERE d.pessoa_id = NEW.pessoa_id AND d.status = 'ativo' AND e.tipo = 'mesa'
                           AND d.id <> NEW.id
                           AND d.inicio < NEW.termino AND d.termino > NEW.inicio
                     )
                BEGIN
                    SELECT RAISE(ABORT, 'D4: pessoa não pode acumular dois encargos da Mesa no mesmo período');
                END;
                SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER encargos_tipo_imutavel
                BEFORE UPDATE OF tipo ON encargos
                WHEN NEW.tipo <> OLD.tipo
                BEGIN
                    SELECT RAISE(ABORT, 'D4: tipo do encargo é imutável (moderação/mesa)');
                END;
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS encargos_tipo_imutavel ON encargos');
            DB::statement('DROP FUNCTION IF EXISTS quarentena_impede_mudanca_tipo_encargo()');
            DB::statement('DROP TRIGGER IF EXISTS designacoes_sem_acumulo_mesa ON designacoes_servico');
            DB::statement('DROP FUNCTION IF EXISTS quarentena_bloqueia_acumulo_mesa()');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS encargos_tipo_imutavel');
            DB::statement('DROP TRIGGER IF EXISTS designacoes_mesa_insert');
            DB::statement('DROP TRIGGER IF EXISTS designacoes_mesa_update');
        }
        // Reverte apenas as capacidades introduzidas por esta migration que ainda não têm vínculos.
        $chaves = ['gestao_configuracao', 'gestao_agenda', 'gestao_escala', 'gestao_recepcao', 'gestao_atendimento'];
        DB::table('permissoes')
            ->whereIn('chave', $chaves)
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))->from('permissoes_usuario')->whereColumn('permissoes_usuario.permissao_id', 'permissoes.id');
            })
            ->delete();
        Schema::table('password_reset_tokens', function (Blueprint $table): void {
            $table->dropColumn(['tentativas', 'expira_em', 'usado_em']);
        });
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->dropColumn('pendente_ativacao');
        });
    }
};
