<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grupos_mensagem', function (Blueprint $table): void {
            $table->id();
            $table->string('nome', 120);
            $table->text('identificador_cipher');
            $table->string('identificador_hash', 64)->unique();
            $table->string('finalidade', 60);
            $table->boolean('ativo')->default(true);
            $table->foreignId('autorizado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestampTz('autorizado_em')->nullable();
            $table->timestampsTz();
        });

        Schema::create('rotinas_programadas', function (Blueprint $table): void {
            $table->id();
            $table->string('chave', 80)->unique();
            $table->string('nome', 120);
            $table->boolean('ativo')->default(false);
            $table->jsonb('agenda')->nullable();
            $table->string('dono_modulo', 60)->default('comunicacao');
            $table->timestampTz('proxima_execucao')->nullable();
            $table->unsignedBigInteger('versao')->default(1);
            $table->string('modelo_chave', 80)->nullable();
            $table->text('destino_ref_cipher')->nullable();
            $table->timestampsTz();
        });

        Schema::create('execucoes_rotinas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rotina_id')->nullable()->constrained('rotinas_programadas')->restrictOnDelete();
            $table->string('rotina_chave', 80);
            $table->timestampTz('iniciada_em');
            $table->timestampTz('terminada_em')->nullable();
            $table->string('status', 30);
            $table->string('correlacao', 64);
            $table->string('erro_redigido', 500)->nullable();
            $table->timestampTz('heartbeat_em')->nullable();
            $table->timestampsTz();
        });

        Schema::create('mensagens_saida', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('grupo_id')->nullable()->constrained('grupos_mensagem')->restrictOnDelete();
            $table->text('destinatario_cipher')->nullable();
            $table->string('modelo_chave', 80);
            $table->unsignedBigInteger('modelo_versao')->default(1);
            $table->string('dono_modulo', 60)->default('comunicacao');
            $table->string('origem', 30);
            $table->string('correlacao', 64);
            $table->string('status', 30)->default('pendente');
            $table->string('chave_idempotencia', 128)->unique();
            $table->string('externo_id', 120)->nullable();
            $table->unsignedInteger('tentativas')->default(0);
            $table->timestampTz('agendada_em')->nullable();
            $table->timestampTz('proxima_tentativa_em')->nullable();
            $table->timestampTz('atualizado_em');
            $table->timestampTz('ultima_tentativa_provedor_em')->nullable();
            $table->timestampTz('falha_provedor_em')->nullable();
            $table->foreignId('rotina_id')->nullable()->constrained('rotinas_programadas')->restrictOnDelete();
            $table->unsignedBigInteger('origem_versao')->nullable();
            $table->foreignId('evento_id')->nullable()->constrained('eventos_outbox')->restrictOnDelete();
            $table->string('papel', 10)->nullable();
            $table->string('erro_redigido', 500)->nullable();
            $table->text('contexto_cifrado')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('tentativas_mensagem', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mensagem_id')->constrained('mensagens_saida')->restrictOnDelete();
            $table->unsignedInteger('tentativa');
            $table->timestampTz('iniciada_em');
            $table->string('resultado', 30)->default('em_andamento');
            $table->boolean('falha_provedor')->default(false);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE grupos_mensagem ADD CONSTRAINT grupos_mensagem_nome_check CHECK (nome <> '')");
            DB::statement("ALTER TABLE grupos_mensagem ADD CONSTRAINT grupos_mensagem_finalidade_check CHECK (finalidade <> '')");
            DB::statement('ALTER TABLE rotinas_programadas ADD CONSTRAINT rotinas_programadas_versao_check CHECK (versao >= 1)');
            DB::statement("ALTER TABLE rotinas_programadas ADD CONSTRAINT rotinas_programadas_chave_check CHECK (chave <> '')");
            DB::statement("ALTER TABLE mensagens_saida ADD CONSTRAINT mensagens_saida_status_check CHECK (status IN ('pendente','processando','aceito_tecnico','falha','desconhecido','suspenso'))");
            DB::statement('ALTER TABLE mensagens_saida ADD CONSTRAINT mensagens_saida_modelo_versao_check CHECK (modelo_versao >= 1)');
            DB::statement('ALTER TABLE mensagens_saida ADD CONSTRAINT mensagens_saida_tentativas_check CHECK (tentativas >= 0)');
            DB::statement("ALTER TABLE mensagens_saida ADD CONSTRAINT mensagens_saida_origem_check CHECK (origem IN ('web','rotina','evento'))");
            DB::statement("ALTER TABLE mensagens_saida ADD CONSTRAINT mensagens_saida_papel_check CHECK (papel IS NULL OR papel IN ('CG','SG'))");
            DB::statement("ALTER TABLE execucoes_rotinas ADD CONSTRAINT execucoes_rotinas_status_check CHECK (status IN ('em_execucao','sucesso','falha','parcial'))");
            DB::statement("ALTER TABLE tentativas_mensagem ADD CONSTRAINT tentativas_mensagem_resultado_check CHECK (resultado IN ('em_andamento','aceito_tecnico','falha','desconhecido','suspenso'))");
            DB::statement('ALTER TABLE tentativas_mensagem ADD CONSTRAINT tentativas_mensagem_tentativa_check CHECK (tentativa >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tentativas_mensagem');
        Schema::dropIfExists('mensagens_saida');
        Schema::dropIfExists('execucoes_rotinas');
        Schema::dropIfExists('rotinas_programadas');
        Schema::dropIfExists('grupos_mensagem');
    }
};
