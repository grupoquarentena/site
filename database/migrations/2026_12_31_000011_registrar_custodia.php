<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custodias', function (Blueprint $table): void {
            $table->id();
            $table->string('instalacao_id', 80);
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('referencia_cofre', 200);
            $table->string('politica_versao', 60);
            $table->unsignedBigInteger('versao');
            $table->string('metodo_mfa', 40);
            $table->string('verificador', 128);
            $table->string('estado', 20)->default('ativa');
            $table->unsignedBigInteger('revisao')->default(1);
            $table->timestampTz('revogada_em')->nullable();
            $table->timestampsTz();
            $table->index(['instalacao_id', 'usuario_id', 'estado']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE custodias ADD CONSTRAINT custodias_estado_check CHECK (estado IN ('ativa', 'revogada'))");
            DB::statement('ALTER TABLE custodias ADD CONSTRAINT custodias_revisao_check CHECK (revisao >= 1)');
            DB::statement('ALTER TABLE custodias ADD CONSTRAINT custodias_versao_check CHECK (versao >= 1)');
            DB::statement("CREATE UNIQUE INDEX custodias_ativa_unica ON custodias (instalacao_id, usuario_id) WHERE estado = 'ativa'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('custodias');
    }
};
