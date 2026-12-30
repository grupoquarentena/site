<?php

use App\Funcionalidades\Identidade\NomeBusca;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pessoas', function (Blueprint $table): void {
            $table->text('telefone_cipher')->nullable();
            $table->text('email_cipher')->nullable();
            $table->string('estado', 2)->nullable();
            $table->string('pais', 60)->nullable();
            $table->unsignedBigInteger('revisao')->default(1);
        });

        Schema::table('usuarios', function (Blueprint $table): void {
            $table->unsignedBigInteger('versao_autenticacao')->default(1);
            $table->unsignedBigInteger('revisao')->default(1);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pessoas ADD CONSTRAINT pessoas_revisao_check CHECK (revisao >= 1)');
            DB::statement('ALTER TABLE usuarios ADD CONSTRAINT usuarios_versao_autenticacao_check CHECK (versao_autenticacao >= 1)');
            DB::statement('ALTER TABLE usuarios ADD CONSTRAINT usuarios_revisao_check CHECK (revisao >= 1)');
        }

        // Backfill seguro do nome_busca para registros anteriores, preservando PK e sem duplicar identidade.
        DB::table('pessoas')->whereNull('nome_busca')->orderBy('id')->chunkById(200, function ($linhas): void {
            foreach ($linhas as $linha) {
                DB::table('pessoas')->where('id', $linha->id)->whereNull('nome_busca')
                    ->update(['nome_busca' => NomeBusca::normalizar((string) $linha->nome_exibicao)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->dropColumn(['versao_autenticacao', 'revisao']);
        });

        Schema::table('pessoas', function (Blueprint $table): void {
            $table->dropColumn(['telefone_cipher', 'email_cipher', 'estado', 'pais', 'revisao']);
        });
    }
};
