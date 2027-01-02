<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_reuniao', function (Blueprint $table): void {
            $table->id();
            $table->string('nome', 80);
            $table->string('formato', 20)->default('online');
            $table->string('elegibilidade', 20)->default('aberta');
            $table->boolean('ativo')->default(true);
            $table->unsignedBigInteger('versao')->default(1);
            $table->timestampsTz();
            $table->unique('nome');
        });

        Schema::create('reunioes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tipo_padrao_id')->constrained('tipos_reuniao')->restrictOnDelete();
            $table->string('nome', 120);
            $table->boolean('ativo')->default(true);
            $table->string('zoom_url_publica', 500)->nullable();
            $table->string('zoom_id_publico', 60)->nullable();
            $table->string('orientacao_publica', 500)->nullable();
            $table->unsignedBigInteger('versao')->default(1);
            $table->timestampsTz();
        });

        Schema::create('horarios_reuniao', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reuniao_id')->constrained('reunioes')->restrictOnDelete();
            $table->foreignId('encargo_id')->constrained('encargos')->restrictOnDelete();
            $table->unsignedTinyInteger('dia_semana');
            $table->time('inicio_local');
            $table->time('fim_local');
            $table->string('fuso', 64)->default('America/Bahia');
            $table->boolean('ativo')->default(true);
            $table->unsignedBigInteger('versao')->default(1);
            $table->timestampsTz();
            $table->index(['reuniao_id', 'dia_semana']);
        });

        Schema::create('ocorrencias_reuniao', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('horario_reuniao_id')->constrained('horarios_reuniao')->restrictOnDelete();
            $table->foreignId('reuniao_id')->constrained('reunioes')->restrictOnDelete();
            $table->foreignId('tipo_reuniao_id')->constrained('tipos_reuniao')->restrictOnDelete();
            $table->string('origem', 64)->default('recorrente');
            $table->date('data_local');
            $table->string('fuso', 64);
            $table->timestampTz('inicio_utc');
            $table->timestampTz('fim_utc');
            $table->string('estado', 16)->default('ativa');
            $table->string('motivo_cancelamento', 500)->nullable();
            $table->unsignedBigInteger('versao')->default(1);
            $table->timestampsTz();
            $table->unique(['horario_reuniao_id', 'data_local', 'origem']);
            $table->index(['inicio_utc', 'estado']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE tipos_reuniao ADD CONSTRAINT tipos_formato_check CHECK (formato IN ('online', 'presencial', 'hibrida'))");
            DB::statement("ALTER TABLE tipos_reuniao ADD CONSTRAINT tipos_elegibilidade_check CHECK (elegibilidade IN ('aberta', 'fechada', 'estudo'))");
            DB::statement('ALTER TABLE tipos_reuniao ADD CONSTRAINT tipos_versao_check CHECK (versao >= 1)');
            DB::statement('ALTER TABLE reunioes ADD CONSTRAINT reunioes_versao_check CHECK (versao >= 1)');
            DB::statement("ALTER TABLE reunioes ADD CONSTRAINT reunioes_zoom_url_check CHECK (zoom_url_publica IS NULL OR zoom_url_publica LIKE 'https://%')");
            DB::statement('ALTER TABLE horarios_reuniao ADD CONSTRAINT horarios_dia_check CHECK (dia_semana BETWEEN 1 AND 7)');
            DB::statement('ALTER TABLE horarios_reuniao ADD CONSTRAINT horarios_intervalo_check CHECK (fim_local > inicio_local)');
            DB::statement('ALTER TABLE horarios_reuniao ADD CONSTRAINT horarios_versao_check CHECK (versao >= 1)');
            DB::statement('ALTER TABLE ocorrencias_reuniao ADD CONSTRAINT ocorrencias_intervalo_check CHECK (fim_utc > inicio_utc)');
            DB::statement("ALTER TABLE ocorrencias_reuniao ADD CONSTRAINT ocorrencias_estado_check CHECK (estado IN ('ativa', 'cancelada'))");
            DB::statement("ALTER TABLE ocorrencias_reuniao ADD CONSTRAINT ocorrencias_motivo_check CHECK (estado <> 'cancelada' OR (motivo_cancelamento IS NOT NULL AND motivo_cancelamento <> ''))");
            DB::statement('ALTER TABLE ocorrencias_reuniao ADD CONSTRAINT ocorrencias_versao_check CHECK (versao >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ocorrencias_reuniao');
        Schema::dropIfExists('horarios_reuniao');
        Schema::dropIfExists('reunioes');
        Schema::dropIfExists('tipos_reuniao');
    }
};
