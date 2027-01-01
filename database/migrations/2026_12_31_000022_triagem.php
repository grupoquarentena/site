<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitacoes_atendimento', function (Blueprint $table): void {
            $table->foreignId('responsavel_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('alvo_tipo', 60)->nullable();
            $table->string('alvo_id', 120)->nullable();
            $table->string('pendencia', 500)->nullable();
            $table->text('projecao_sanitizada')->nullable();
            $table->timestampTz('projecao_liberada_em')->nullable();
            $table->string('conferencia_ref', 200)->nullable();
            $table->text('contato_liberado_cifrado')->nullable();
        });

        Schema::create('tratamentos_atendimento', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('solicitacao_id')->constrained('solicitacoes_atendimento')->restrictOnDelete();
            $table->unsignedBigInteger('versao');
            $table->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            $table->timestampTz('instante_utc');
            $table->string('acao', 20);
            $table->string('estado', 20);
            $table->string('decisao', 20)->nullable();
            $table->string('motivo', 1000)->nullable();
            $table->string('conferencia_ref', 200)->nullable();
            $table->text('projecao_sanitizada')->nullable();
            $table->string('efeito_ref', 200)->nullable();
            $table->string('encaminhamento_ref', 200)->nullable();
            $table->text('resposta_cifrada')->nullable();
            $table->text('destino_canal_cifrado')->nullable();
            $table->string('resultado', 20)->nullable();
            $table->string('correlacao', 64);
            $table->timestampsTz();
            $table->unique(['solicitacao_id', 'versao']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE solicitacoes_atendimento DROP CONSTRAINT IF EXISTS solicitacoes_estado_check');
            DB::statement("ALTER TABLE solicitacoes_atendimento ADD CONSTRAINT solicitacoes_estado_check CHECK (estado IN ('recebida', 'em_analise', 'atendida', 'indeferida'))");
            DB::statement('ALTER TABLE solicitacoes_atendimento ADD CONSTRAINT solicitacoes_alvo_par_check CHECK ((alvo_tipo IS NULL) = (alvo_id IS NULL))');
            DB::statement("ALTER TABLE tratamentos_atendimento ADD CONSTRAINT tratamentos_acao_check CHECK (acao IN ('atribuir','conferir','liberar','vincular','decidir','encaminhar','executar','responder'))");
            DB::statement("ALTER TABLE tratamentos_atendimento ADD CONSTRAINT tratamentos_estado_check CHECK (estado IN ('recebida','em_analise','atendida','indeferida'))");
            DB::statement("ALTER TABLE tratamentos_atendimento ADD CONSTRAINT tratamentos_resultado_check CHECK (resultado IS NULL OR resultado IN ('preparada','tentativa','entregue','falha','desconhecido'))");
            DB::statement('ALTER TABLE tratamentos_atendimento ADD CONSTRAINT tratamentos_versao_check CHECK (versao >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tratamentos_atendimento');
        Schema::table('solicitacoes_atendimento', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('responsavel_id');
            $table->dropColumn(['alvo_tipo', 'alvo_id', 'pendencia', 'projecao_sanitizada', 'projecao_liberada_em', 'conferencia_ref', 'contato_liberado_cifrado']);
        });
    }
};
