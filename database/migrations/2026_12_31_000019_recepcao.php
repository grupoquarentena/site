<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitacoes_atendimento', function (Blueprint $table): void {
            $table->id();
            $table->string('protocolo', 40)->unique();
            $table->string('categoria', 60);
            $table->text('assunto_cifrado')->nullable();
            $table->text('relato_cifrado');
            $table->text('contato_cifrado')->nullable();
            $table->string('chave_ref', 100);
            $table->string('contexto_protegido', 64);
            $table->string('submissao_protegida', 64);
            $table->text('identidade_operacao_protegida');
            $table->string('estado', 20)->default('recebida');
            $table->unsignedBigInteger('versao')->default(1);
            $table->string('correlacao', 64);
            $table->timestampTz('recebida_em');
            $table->timestampsTz();
            $table->unique(['contexto_protegido', 'submissao_protegida'], 'solicitacoes_contexto_submissao_unique');
        });

        Schema::create('eventos_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('tipo', 60);
            $table->string('versao_contrato', 20);
            $table->string('chave_evento', 128)->unique();
            $table->foreignId('solicitacao_id')->constrained('solicitacoes_atendimento')->restrictOnDelete();
            $table->timestampTz('ocorrido_em');
            $table->string('correlacao', 64);
            $table->string('categoria', 60);
            $table->string('finalidade', 60);
            $table->jsonb('intencoes');
            $table->string('estado', 20)->default('pendente');
            $table->timestampsTz();
            $table->unique(['solicitacao_id', 'tipo'], 'eventos_outbox_solicitacao_tipo_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE solicitacoes_atendimento ADD CONSTRAINT solicitacoes_versao_check CHECK (versao >= 1)');
            DB::statement("ALTER TABLE solicitacoes_atendimento ADD CONSTRAINT solicitacoes_estado_check CHECK (estado IN ('recebida'))");
            DB::statement("ALTER TABLE solicitacoes_atendimento ADD CONSTRAINT solicitacoes_relato_check CHECK (relato_cifrado <> '')");
            DB::statement("ALTER TABLE eventos_outbox ADD CONSTRAINT outbox_estado_check CHECK (estado IN ('pendente'))");
            DB::statement("ALTER TABLE eventos_outbox ADD CONSTRAINT outbox_intencoes_check CHECK (jsonb_typeof(intencoes) = 'array' AND jsonb_array_length(intencoes) = 2)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_outbox');
        Schema::dropIfExists('solicitacoes_atendimento');
    }
};
