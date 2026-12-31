<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regras_servico', function (Blueprint $table): void {
            $table->id();
            $table->string('chave', 80)->unique();
            $table->boolean('habilitada')->default(false);
            $table->unsignedBigInteger('revisao')->default(1);
            $table->foreignId('autor_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('confirmacoes_servico', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('designacao_id')->constrained('designacoes_servico')->restrictOnDelete();
            $table->foreignId('regra_id')->constrained('regras_servico')->restrictOnDelete();
            $table->unsignedBigInteger('versao_regra');
            $table->string('confirmador_ref', 200);
            $table->foreignId('registrado_por_usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('motivo', 500);
            $table->string('referencia', 200);
            $table->uuid('correlacao_id');
            $table->string('estado', 20)->default('pendente');
            $table->unsignedBigInteger('revisao')->default(1);
            $table->timestampTz('processado_em')->nullable();
            $table->timestampsTz();
            $table->index(['estado', 'designacao_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE confirmacoes_servico ADD CONSTRAINT confirmacoes_servico_estado_check CHECK (estado IN ('pendente', 'aplicada', 'cancelada'))");
            DB::statement('ALTER TABLE confirmacoes_servico ADD CONSTRAINT confirmacoes_servico_revisao_check CHECK (revisao >= 1)');
            DB::statement('ALTER TABLE confirmacoes_servico ADD CONSTRAINT confirmacoes_servico_versao_check CHECK (versao_regra >= 1)');
            // Unicidade do efeito: uma única confirmação aplicada por designação/regra/versão.
            DB::statement("CREATE UNIQUE INDEX confirmacoes_servico_efeito_unico ON confirmacoes_servico (designacao_id, regra_id, versao_regra) WHERE estado = 'aplicada'");
            DB::statement('ALTER TABLE regras_servico ADD CONSTRAINT regras_servico_revisao_check CHECK (revisao >= 1)');
        }

        // Regra própria deste fluxo inicia desabilitada (habilitação institucional explícita é obrigatória).
        if (DB::table('regras_servico')->where('chave', 'destituicao_duas_faltas_recaida')->doesntExist()) {
            DB::table('regras_servico')->insert([
                'chave' => 'destituicao_duas_faltas_recaida',
                'habilitada' => false,
                'revisao' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('confirmacoes_servico');
        Schema::dropIfExists('regras_servico');
    }
};
