<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('designacoes_servico', function (Blueprint $table): void {
            $table->unsignedBigInteger('horario_reuniao_id')->nullable()->index();
        });

        Schema::create('escalas_reuniao', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ocorrencia_id')->constrained('ocorrencias_reuniao')->restrictOnDelete();
            $table->foreignId('designacao_servico_id')->constrained('designacoes_servico')->restrictOnDelete();
            $table->foreignId('pessoa_id')->constrained('pessoas')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('funcao', 10);
            $table->string('aptidao_ref', 200);
            $table->timestampTz('inicio_utc');
            $table->timestampTz('fim_utc');
            $table->foreignId('anterior_id')->nullable()->constrained('escalas_reuniao')->restrictOnDelete();
            $table->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('motivo', 500);
            $table->unsignedBigInteger('versao')->default(1);
            $table->timestampTz('registrada_em');
            $table->timestampTz('substituida_em')->nullable();
            $table->timestampsTz();
            $table->index(['ocorrencia_id', 'funcao']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE designacoes_servico ADD CONSTRAINT designacoes_horario_reuniao_fk FOREIGN KEY (horario_reuniao_id) REFERENCES horarios_reuniao(id) ON DELETE RESTRICT');
            DB::statement("ALTER TABLE escalas_reuniao ADD CONSTRAINT escalas_funcao_check CHECK (funcao IN ('fala', 'chat'))");
            DB::statement('ALTER TABLE escalas_reuniao ADD CONSTRAINT escalas_intervalo_check CHECK (fim_utc > inicio_utc)');
            DB::statement('ALTER TABLE escalas_reuniao ADD CONSTRAINT escalas_versao_check CHECK (versao >= 1)');
            DB::statement("ALTER TABLE escalas_reuniao ADD CONSTRAINT escalas_aptidao_check CHECK (aptidao_ref <> '')");
            DB::statement("ALTER TABLE escalas_reuniao ADD CONSTRAINT escalas_motivo_check CHECK (motivo <> '')");
        }

        // Unicidade parcial das versões correntes (funciona em PostgreSQL e SQLite; histórico permanece livre).
        DB::statement('CREATE UNIQUE INDEX escalas_vigentes_funcao_unique ON escalas_reuniao (ocorrencia_id, funcao) WHERE substituida_em IS NULL');
        DB::statement('CREATE UNIQUE INDEX escalas_vigentes_pessoa_unique ON escalas_reuniao (ocorrencia_id, pessoa_id) WHERE substituida_em IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS escalas_vigentes_pessoa_unique');
        DB::statement('DROP INDEX IF EXISTS escalas_vigentes_funcao_unique');
        Schema::dropIfExists('escalas_reuniao');
        Schema::table('designacoes_servico', function (Blueprint $table): void {
            $table->dropColumn('horario_reuniao_id');
        });
    }
};
