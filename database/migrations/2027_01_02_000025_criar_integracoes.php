<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A tabela `configuracoes` já pertence aos textos institucionais versionados (Story 2.1).
        // A configuração de conectividade usa `integracoes` para não colidir com o contrato existente.
        Schema::create('integracoes', function (Blueprint $table): void {
            $table->id();
            $table->string('chave', 60)->unique();
            $table->string('nome', 120);
            $table->string('endpoint', 500)->nullable();
            $table->string('versao_api', 30)->default('v1');
            $table->string('webhook_url', 500)->nullable();
            $table->jsonb('parametros')->nullable();
            $table->boolean('ativo')->default(false);
            $table->string('editavel_por', 120)->default('CG,SG');
            $table->string('escopo', 60)->default('comunicacao');
            $table->foreignId('modificado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->unsignedBigInteger('revisao')->default(1);
            $table->unsignedBigInteger('teste_seq')->default(0);
            $table->timestampsTz();
        });

        Schema::create('credenciais_integracao', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('integracao_id')->constrained('integracoes')->restrictOnDelete();
            $table->string('provedor', 60);
            $table->string('segredo_ref', 120);
            $table->text('segredo_cifrado')->nullable();
            $table->timestampTz('rotacionado_em');
            $table->unsignedBigInteger('versao');
            $table->timestampTz('confirmada_em')->nullable();
            $table->string('endpoint_confirmado', 500)->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['integracao_id', 'versao']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE integracoes ADD CONSTRAINT integracoes_chave_check CHECK (chave <> '')");
            DB::statement("ALTER TABLE integracoes ADD CONSTRAINT integracoes_nome_check CHECK (nome <> '')");
            DB::statement('ALTER TABLE integracoes ADD CONSTRAINT integracoes_revisao_check CHECK (revisao >= 1)');
            DB::statement('ALTER TABLE integracoes ADD CONSTRAINT integracoes_teste_seq_check CHECK (teste_seq >= 0)');
            DB::statement("ALTER TABLE integracoes ADD CONSTRAINT integracoes_escopo_check CHECK (escopo IN ('comunicacao'))");
            DB::statement('ALTER TABLE credenciais_integracao ADD CONSTRAINT credenciais_versao_check CHECK (versao >= 1)');
            DB::statement("ALTER TABLE credenciais_integracao ADD CONSTRAINT credenciais_segredo_ref_check CHECK (segredo_ref <> '')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credenciais_integracao');
        Schema::dropIfExists('integracoes');
    }
};
