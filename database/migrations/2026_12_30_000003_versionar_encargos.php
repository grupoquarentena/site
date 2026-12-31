<?php

use App\Funcionalidades\Servico\CatalogoEncargos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('encargos', function (Blueprint $table): void {
            $table->jsonb('responsabilidades')->nullable();
            $table->unsignedSmallInteger('duracao_quantidade')->nullable();
            $table->string('duracao_unidade', 10)->nullable();
            $table->string('decisao_ref', 200)->nullable();
            $table->unsignedBigInteger('revisao')->default(1);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE encargos ADD CONSTRAINT encargos_duracao_unidade_check CHECK (duracao_unidade IS NULL OR duracao_unidade IN ('mes', 'ano'))");
            DB::statement('ALTER TABLE encargos ADD CONSTRAINT encargos_duracao_quantidade_check CHECK (duracao_quantidade IS NULL OR duracao_quantidade >= 1)');
            DB::statement('ALTER TABLE encargos ADD CONSTRAINT encargos_revisao_check CHECK (revisao >= 1)');
        }

        // Completa o catálogo institucional mínimo (seis cargos + função única de moderação) sem duplicar códigos/nomes.
        app(CatalogoEncargos::class)->garantir();
    }

    public function down(): void
    {
        Schema::table('encargos', function (Blueprint $table): void {
            $table->dropColumn(['responsabilidades', 'duracao_quantidade', 'duracao_unidade', 'decisao_ref', 'revisao']);
        });
    }
};
