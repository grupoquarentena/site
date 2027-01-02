<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modelos_mensagem', function (Blueprint $table): void {
            $table->id();
            $table->string('chave', 80)->unique();
            $table->string('nome', 120);
            $table->string('tipo', 20)->default('mensagem');
            $table->boolean('ativo')->default(false);
            $table->text('conteudo_cipher')->nullable();
            $table->jsonb('variaveis')->default('[]');
            $table->unsignedBigInteger('versao')->default(0);
            $table->unsignedBigInteger('revisao')->default(0);
            $table->timestampTz('aprovado_em')->nullable();
            $table->foreignId('autor_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('versoes_modelo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('modelo_id')->constrained('modelos_mensagem')->restrictOnDelete();
            $table->unsignedBigInteger('versao');
            $table->text('conteudo_cipher');
            $table->jsonb('variaveis')->default('[]');
            $table->foreignId('autor_id')->constrained('usuarios')->restrictOnDelete();
            $table->timestampTz('criado_em');
            $table->timestampTz('aprovado_em')->nullable();
            $table->unique(['modelo_id', 'versao']);
        });

        Schema::create('previas_modelo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('modelo_id')->constrained('modelos_mensagem')->restrictOnDelete();
            $table->unsignedBigInteger('versao');
            $table->string('hash_conteudo', 64);
            $table->foreignId('operador_id')->constrained('usuarios')->restrictOnDelete();
            $table->timestampTz('criado_em');
            $table->timestampTz('usado_em')->nullable();
            $table->index(['modelo_id', 'versao']);
        });

        Schema::table('mensagens_saida', function (Blueprint $table): void {
            $table->unsignedBigInteger('modelo_id')->nullable()->index();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE modelos_mensagem ADD CONSTRAINT modelos_mensagem_tipo_check CHECK (tipo IN ('mensagem','comando'))");
            DB::statement("ALTER TABLE modelos_mensagem ADD CONSTRAINT modelos_mensagem_chave_check CHECK (chave <> '')");
            DB::statement('ALTER TABLE versoes_modelo ADD CONSTRAINT versoes_modelo_versao_check CHECK (versao >= 1)');
            DB::statement("ALTER TABLE previas_modelo ADD CONSTRAINT previas_modelo_hash_check CHECK (hash_conteudo <> '')");
            DB::statement("ALTER TABLE versoes_modelo ADD CONSTRAINT versoes_modelo_conteudo_check CHECK (conteudo_cipher <> '')");
            DB::statement('ALTER TABLE mensagens_saida ADD CONSTRAINT mensagens_saida_modelo_id_foreign FOREIGN KEY (modelo_id) REFERENCES modelos_mensagem(id) ON DELETE RESTRICT');

            DB::statement("CREATE OR REPLACE FUNCTION quarentena_protege_versao_modelo() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Versão de modelo não pode ser excluída';
                END IF;
                IF NEW.modelo_id IS DISTINCT FROM OLD.modelo_id OR NEW.versao IS DISTINCT FROM OLD.versao
                   OR NEW.conteudo_cipher IS DISTINCT FROM OLD.conteudo_cipher
                   OR NEW.variaveis::text IS DISTINCT FROM OLD.variaveis::text
                   OR NEW.autor_id IS DISTINCT FROM OLD.autor_id OR NEW.criado_em IS DISTINCT FROM OLD.criado_em
                   OR (OLD.aprovado_em IS NOT NULL AND NEW.aprovado_em IS DISTINCT FROM OLD.aprovado_em) THEN
                    RAISE EXCEPTION 'Versão de modelo é imutável';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql");
            DB::statement('CREATE TRIGGER versoes_modelo_imutavel BEFORE UPDATE OR DELETE ON versoes_modelo FOR EACH ROW EXECUTE FUNCTION quarentena_protege_versao_modelo()');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE mensagens_saida DROP CONSTRAINT IF EXISTS mensagens_saida_modelo_id_foreign');
        }
        Schema::table('mensagens_saida', function (Blueprint $table): void {
            $table->dropIndex(['modelo_id']);
            $table->dropColumn('modelo_id');
        });
        Schema::dropIfExists('previas_modelo');
        Schema::dropIfExists('versoes_modelo');
        Schema::dropIfExists('modelos_mensagem');
    }
};
