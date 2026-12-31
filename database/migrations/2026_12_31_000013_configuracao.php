<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracoes', function (Blueprint $table): void {
            $table->id();
            $table->string('chave', 80);
            $table->unsignedBigInteger('versao');
            $table->jsonb('valor_publicavel');
            $table->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            $table->timestampTz('criado_em');
            $table->unique(['chave', 'versao']);
            $table->index('chave');
        });

        Schema::create('referencias_publicas', function (Blueprint $table): void {
            $table->id();
            $table->string('rotulo', 120);
            $table->string('url', 500);
            $table->string('classificacao', 20)->default('publica');
            $table->boolean('ativa')->default(true);
            $table->unsignedBigInteger('revisao')->default(1);
            $table->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE configuracoes ADD CONSTRAINT configuracoes_versao_check CHECK (versao >= 1)');
            DB::statement('ALTER TABLE configuracoes ADD CONSTRAINT configuracoes_chave_check CHECK (chave <> \'\')');
            DB::statement("ALTER TABLE referencias_publicas ADD CONSTRAINT referencias_classificacao_check CHECK (classificacao IN ('publica', 'restrita', 'privada'))");
            DB::statement('ALTER TABLE referencias_publicas ADD CONSTRAINT referencias_revisao_check CHECK (revisao >= 1)');
            DB::statement("ALTER TABLE referencias_publicas ADD CONSTRAINT referencias_url_check CHECK (url LIKE 'https://%')");
            DB::statement("ALTER TABLE referencias_publicas ADD CONSTRAINT referencias_rotulo_check CHECK (rotulo <> '')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('referencias_publicas');
        Schema::dropIfExists('configuracoes');
    }
};
