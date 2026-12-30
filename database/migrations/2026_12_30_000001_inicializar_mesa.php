<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('encargos', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nome', 120)->unique();
            $table->string('tipo', 30)->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestampsTz();
        });

        Schema::create('designacoes_servico', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pessoa_id')->constrained('pessoas')->restrictOnDelete();
            $table->foreignId('encargo_id')->constrained('encargos')->restrictOnDelete();
            $table->timestampTz('inicio');
            $table->timestampTz('termino');
            $table->string('status', 20);
            $table->timestampsTz();
            $table->index(['pessoa_id', 'status']);
            $table->index(['encargo_id', 'status']);
        });

        Schema::create('auditorias', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('ator_tipo', 20);
            $table->string('ator_referencia', 120)->nullable();
            $table->uuid('correlacao_id');
            $table->string('origem', 30);
            $table->string('ip_origem', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('modulo', 60);
            $table->text('justificativa')->nullable();
            $table->string('tipo_acesso', 30)->nullable();
            $table->string('acao', 120);
            $table->string('entidade', 60)->nullable();
            $table->string('entidade_id', 64)->nullable();
            $table->jsonb('antes_redigido')->nullable();
            $table->jsonb('depois_redigido')->nullable();
            $table->timestampTz('ocorrido_em');
            $table->index(['modulo', 'acao']);
            $table->index('correlacao_id');
        });

        Schema::create('inicializacoes', function (Blueprint $table): void {
            $table->id();
            $table->string('instalacao_id', 120)->unique();
            $table->boolean('singleton')->default(true)->unique();
            $table->string('prova_id', 64)->unique();
            $table->timestampTz('consumida_em');
            $table->foreignId('operador_id')->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('beneficiario_id')->constrained('pessoas')->restrictOnDelete();
            $table->foreignId('designacao_id')->unique()->constrained('designacoes_servico')->restrictOnDelete();
            $table->foreignId('auditoria_id')->constrained('auditorias')->restrictOnDelete();
            $table->string('aprovador', 150);
            $table->string('referencia', 200);
            $table->string('digest', 64);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE designacoes_servico ADD CONSTRAINT designacoes_servico_status_check CHECK (status IN ('ativo', 'concluido', 'entregue', 'destituido'))");
            DB::statement('ALTER TABLE designacoes_servico ADD CONSTRAINT designacoes_servico_intervalo_check CHECK (inicio <= termino)');
            DB::statement('ALTER TABLE inicializacoes ADD CONSTRAINT inicializacoes_singleton_check CHECK (singleton IS TRUE)');
            DB::statement("ALTER TABLE auditorias ADD CONSTRAINT auditorias_ator_tipo_check CHECK (ator_tipo IN ('usuario', 'integracao', 'job', 'sistema'))");

            DB::statement(<<<'SQL'
                CREATE OR REPLACE FUNCTION quarentena_bloqueia_mutacao() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'Registro imutável: %', TG_TABLE_NAME USING ERRCODE = '55000';
                END;
                $$;
                SQL);

            foreach (['auditorias', 'inicializacoes'] as $tabela) {
                DB::statement("CREATE TRIGGER {$tabela}_sem_update_delete BEFORE UPDATE OR DELETE ON {$tabela} FOR EACH ROW EXECUTE FUNCTION quarentena_bloqueia_mutacao()");
                DB::statement("CREATE TRIGGER {$tabela}_sem_truncate BEFORE TRUNCATE ON {$tabela} FOR EACH STATEMENT EXECUTE FUNCTION quarentena_bloqueia_mutacao()");
                DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON {$tabela} FROM PUBLIC");
            }
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER designacoes_servico_status_insert BEFORE INSERT ON designacoes_servico WHEN NEW.status NOT IN ('ativo', 'concluido', 'entregue', 'destituido') BEGIN SELECT RAISE(ABORT, 'status inválido'); END");
            DB::statement("CREATE TRIGGER designacoes_servico_status_update BEFORE UPDATE ON designacoes_servico WHEN NEW.status NOT IN ('ativo', 'concluido', 'entregue', 'destituido') BEGIN SELECT RAISE(ABORT, 'status inválido'); END");
            DB::statement('CREATE TRIGGER designacoes_servico_intervalo_insert BEFORE INSERT ON designacoes_servico WHEN NEW.inicio > NEW.termino BEGIN SELECT RAISE(ABORT, \'intervalo inválido\'); END');
            DB::statement('CREATE TRIGGER designacoes_servico_intervalo_update BEFORE UPDATE ON designacoes_servico WHEN NEW.inicio > NEW.termino BEGIN SELECT RAISE(ABORT, \'intervalo inválido\'); END');
            DB::statement('CREATE TRIGGER inicializacoes_singleton_insert BEFORE INSERT ON inicializacoes WHEN NEW.singleton <> 1 BEGIN SELECT RAISE(ABORT, \'singleton inválido\'); END');
            DB::statement("CREATE TRIGGER auditorias_sem_update BEFORE UPDATE ON auditorias BEGIN SELECT RAISE(ABORT, 'Registro imutável'); END");
            DB::statement("CREATE TRIGGER auditorias_sem_delete BEFORE DELETE ON auditorias BEGIN SELECT RAISE(ABORT, 'Registro imutável'); END");
            DB::statement("CREATE TRIGGER inicializacoes_sem_update BEFORE UPDATE ON inicializacoes BEGIN SELECT RAISE(ABORT, 'Registro imutável'); END");
            DB::statement("CREATE TRIGGER inicializacoes_sem_delete BEFORE DELETE ON inicializacoes BEGIN SELECT RAISE(ABORT, 'Registro imutável'); END");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inicializacoes');
        Schema::dropIfExists('auditorias');
        Schema::dropIfExists('designacoes_servico');
        Schema::dropIfExists('encargos');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS quarentena_bloqueia_mutacao()');
        }
    }
};
