<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessoes_elevadas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->string('sessao_id', 128)->unique();
            $table->timestampTz('verificado_em');
            $table->string('mfa_metodo', 40);
            $table->timestampTz('aberto_em');
            $table->timestampTz('expira_em');
            $table->timestampTz('ultima_atividade_em');
            $table->unsignedInteger('limite_inatividade_minutos');
            $table->string('justificativa', 500);
            $table->string('politica_versao', 60);
            $table->unsignedBigInteger('versao_custodia');
            $table->unsignedBigInteger('versao_autenticacao');
            $table->timestampTz('encerrado_em')->nullable();
            $table->string('encerrado_motivo', 30)->nullable();
            $table->unsignedBigInteger('revisao')->default(1);
            $table->timestampsTz();
        });

        Schema::table('auditorias', function (Blueprint $table): void {
            $table->foreignId('sessao_elevada_id')->nullable()->constrained('sessoes_elevadas')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sessoes_elevadas ADD CONSTRAINT sessoes_elevadas_expiracao_check CHECK (expira_em > aberto_em)');
            DB::statement('ALTER TABLE sessoes_elevadas ADD CONSTRAINT sessoes_elevadas_revisao_check CHECK (revisao >= 1)');
            DB::statement("ALTER TABLE sessoes_elevadas ADD CONSTRAINT sessoes_elevadas_motivo_check CHECK (encerrado_motivo IS NULL OR encerrado_motivo IN ('ttl', 'inatividade', 'saida', 'logout', 'revogacao', 'reset', 'inativacao'))");
        }
    }

    public function down(): void
    {
        Schema::table('auditorias', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sessao_elevada_id');
        });
        Schema::dropIfExists('sessoes_elevadas');
    }
};
